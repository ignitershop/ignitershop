<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentTransactionModel;
use IgniterShop\Payments\Contracts\OnlinePaymentDriverInterface;
use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Payments\Data\GatewayPaymentStatus;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Enums\GatewayStatus;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\GatewayOutcomeUnknownException;
use IgniterShop\Payments\Exceptions\NotificationRejectedException;
use IgniterShop\Payments\Services\PaymentService;

/**
 * Orders paid through an online gateway (OnlinePaymentDriverInterface).
 *
 * - begin(): a new gateway payment for an unpaid order, or the pending
 *   one again, recorded in `payment_transactions`; returns where to send
 *   the customer.
 * - handleNotification(): a verified notification names a transaction;
 *   its state is then fetched from the gateway (sync()), never taken from
 *   the notification or a return URL.
 * - sync(): applies the fetched state. Paid moves the transaction once
 *   (a conditional update, so a replay or a concurrent notification does
 *   nothing) and marks the order paid through OrderStatus, which fires
 *   `order.paymentStatusChanged` like a bank transfer marked paid: the
 *   invoice follows. Amount, currency and reference must match
 *   what we created, and the amount must still be the order total.
 * - refund(): all or part of a paid transaction back through the
 *   gateway. Refunding the payment that paid the order in full marks the
 *   order refunded (credit note by the Invoices domain); a partial refund
 *   is only recorded. Fires `order.refunded`. When the gateway does not
 *   say whether it refunded (timeout, server error), the refund stays
 *   pending and keeps its amount reserved until staff check the gateway
 *   and settle it with resolveRefund(), so a retry cannot refund twice.
 */
class OnlinePayments
{
    use RunsInTransaction;

    private readonly PaymentService $payments;
    private readonly PaymentTransactionModel $transactions;
    private readonly OrderModel $orders;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    public function __construct(?PaymentService $payments = null)
    {
        $this->payments     = $payments ?? new PaymentService();
        $this->transactions = model(PaymentTransactionModel::class, false);
        $this->orders       = model(OrderModel::class, false);
        $this->db           = db_connect();
    }

    /**
     * Whether the order's payment method is an online gateway.
     */
    public function isOnline(Order $order): bool
    {
        return $this->payments->online($order->payment_method_code) !== null;
    }

    /**
     * Whether the customer can (still) pay the order online: an online
     * method, not cancelled, payment pending or failed.
     */
    public function canPay(Order $order): bool
    {
        return ! $order->isCancelled()
            && in_array($order->paymentStatus(), [PaymentStatus::Pending, PaymentStatus::Failed], true)
            && $this->isOnline($order);
    }

    /**
     * Starts (or resumes) paying the order and returns the gateway URL to
     * send the customer to; null when the order turned out to be paid.
     *
     * @param string $returnUrl where the gateway sends the customer back
     *
     * @throws GatewayException when the gateway cannot be reached or refuses
     * @throws OrderException   when the order cannot be paid online
     */
    public function begin(Order $order, string $returnUrl): ?string
    {
        $online = $this->payments->online($order->payment_method_code);

        if ($online === null || ! $this->canPay($order)) {
            throw OrderException::withErrors(['payment' => lang('Orders.online.cannotPay')]);
        }

        $latest = $this->transactions->latestPayment($order->id);

        if ($latest instanceof PaymentTransaction && $latest->isPending() && $latest->external_id !== null) {
            $latest = $this->sync($latest);

            if ($latest->status === PaymentTransaction::STATUS_PAID) {
                return null;
            }

            // The customer left the gateway page before paying: the same
            // payment can be finished, so no second one is created.
            if ($latest->isPending() && $latest->redirect_url !== null && $latest->amount === $order->total_gross) {
                return $latest->redirect_url;
            }
        }

        // The order row stays locked until the new payment is recorded, so
        // two requests at once cannot each create a gateway payment: the
        // second one waits and then resumes the first one's payment.
        return $this->transaction($this->db, function () use ($order, $online, $returnUrl): ?string {
            $this->lockOrder($order->id);

            $latest = $this->transactions->latestPayment($order->id);

            if ($latest instanceof PaymentTransaction && $latest->status === PaymentTransaction::STATUS_PAID) {
                return null;
            }

            if ($latest instanceof PaymentTransaction && $latest->isPending() && $latest->external_id !== null && $latest->redirect_url !== null && $latest->amount === $order->total_gross) {
                return $latest->redirect_url;
            }

            return $this->create($order, $online['method'], $online['driver'], $returnUrl);
        });
    }

    /**
     * Applies a gateway notification for the method. Returns the
     * transaction it was about, or null when it is not one of ours.
     *
     * @throws GatewayException              when the status cannot be fetched (the gateway retries)
     * @throws NotificationRejectedException when it does not prove where it comes from
     */
    public function handleNotification(string $paymentMethodCode, GatewayNotification $notification): ?PaymentTransaction
    {
        $online = $this->payments->online($paymentMethodCode);

        if ($online === null) {
            throw new NotificationRejectedException('No online payment method ' . $paymentMethodCode . '.');
        }

        $externalId  = $online['driver']->verifyNotification($notification);
        $transaction = $this->transactions->findPayment($paymentMethodCode, $externalId);

        if (! $transaction instanceof PaymentTransaction) {
            log_message('warning', 'Online payment: notification for unknown transaction {id} ({method}).', ['id' => $externalId, 'method' => $paymentMethodCode]);

            return null;
        }

        return $this->sync($transaction);
    }

    /**
     * Fetches the order's newest payment state from the gateway (return
     * page). Null when the order has no online payment yet.
     *
     * @throws GatewayException
     */
    public function syncLatest(Order $order): ?PaymentTransaction
    {
        $latest = $this->transactions->latestPayment($order->id);

        return $latest instanceof PaymentTransaction ? $this->sync($latest) : null;
    }

    /**
     * Asks the gateway for the transaction's state and applies it.
     *
     * @throws GatewayException
     */
    public function sync(PaymentTransaction $transaction): PaymentTransaction
    {
        if ($transaction->isRefund() || $transaction->external_id === null || ! $transaction->isPending()) {
            return $transaction;
        }

        $online = $this->payments->online($transaction->payment_method_code);

        if ($online === null) {
            return $transaction;
        }

        $status = $online['driver']->fetchStatus($transaction->external_id);
        $order  = $this->orders->find($transaction->order_id);
        assert($order instanceof Order);

        $this->transactions->update($transaction->id, [
            'raw_status' => mb_substr($status->rawStatus, 0, 64),
            'method'     => $status->method,
            'checked_at' => Time::now()->toDateTimeString(),
        ]);

        $mismatch = $this->mismatch($transaction, $status, $order);

        if ($mismatch !== null) {
            log_message('error', 'Online payment {id} of order {number}: {problem}; nothing changed.', [
                'id'      => $transaction->external_id,
                'number'  => $order->number,
                'problem' => $mismatch,
            ]);
            $this->transactions->update($transaction->id, ['error' => $mismatch]);

            return $this->reload($transaction->id);
        }

        if ($status->status === GatewayStatus::Paid && $this->move($transaction, PaymentTransaction::STATUS_PAID, ['paid_at' => Time::now()->toDateTimeString(), 'error' => null])) {
            $this->orderPaid($order, $transaction);
        } elseif ($status->status === GatewayStatus::Cancelled) {
            $this->move($transaction, PaymentTransaction::STATUS_CANCELLED);
        }

        return $this->reload($transaction->id);
    }

    /**
     * The paid transaction that paid the order: its first paid one.
     */
    public function primaryPayment(Order $order): ?PaymentTransaction
    {
        return $this->transactions->paidPayments($order->id)[0] ?? null;
    }

    /**
     * What can still be refunded of a paid transaction.
     */
    public function refundable(PaymentTransaction $payment): int
    {
        if (! $payment->isPaid()) {
            return 0;
        }

        return max(0, $payment->amount - $this->transactions->refundedAmount($payment->id));
    }

    /**
     * Refunds all of what is left of the paid transaction (amount null)
     * or a part of it through the gateway.
     *
     * @param int|null $amount minor units; null for everything still refundable
     *
     * @throws OrderException with a translated message when refused or failed
     */
    public function refund(Order $order, PaymentTransaction $payment, ?int $amount, ?int $userId, ?string $note = null): PaymentTransaction
    {
        $online = $this->payments->online($payment->payment_method_code);

        if ($payment->order_id !== $order->id || ! $payment->isPaid() || $payment->external_id === null || $online === null || ! $online['driver']->supportsRefund()) {
            throw OrderException::withErrors(['amount' => lang('Orders.refund.notRefundable')]);
        }

        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;

        // The order row is locked while the amount is reserved, so two
        // clicks cannot refund the same money twice.
        $refundId = $this->transaction($this->db, function () use ($order, $payment, $amount, $userId, $note): int {
            $this->lockOrder($order->id);

            $left = $this->refundable($payment);
            $amount ??= $left;

            if ($amount < 1 || $amount > $left) {
                throw OrderException::withErrors(['amount' => lang('Orders.refund.amount', [self::money($left)])]);
            }

            $id = $this->transactions->insert([
                'order_id'            => $order->id,
                'type'                => PaymentTransaction::TYPE_REFUND,
                'parent_id'           => $payment->id,
                'payment_method_code' => $payment->payment_method_code,
                'driver'              => $payment->driver,
                'reference'           => $payment->reference,
                'amount'              => $amount,
                'currency'            => $payment->currency,
                'status'              => PaymentTransaction::STATUS_PENDING,
                'note'                => $note,
                'user_id'             => $userId,
            ]);

            if ($id === false) {
                throw OrderException::withErrors($this->transactions->errors());
            }

            return (int) $id;
        });

        $refund = $this->reload($refundId);

        try {
            $online['driver']->refund($payment->external_id, $refund->amount, $refund->currency, $payment->reference);
        } catch (GatewayOutcomeUnknownException $e) {
            $this->transactions->update($refund->id, ['error' => mb_substr($e->getMessage(), 0, 500)]);
            log_message('critical', 'Refund {id} of order {number}: the gateway did not say whether it refunded ({message}); check the gateway and settle the refund in the admin.', [
                'id'      => $refund->id,
                'number'  => $order->number,
                'message' => $e->getMessage(),
            ]);

            throw OrderException::withErrors(['amount' => lang('Orders.refund.unknown')]);
        } catch (GatewayException $e) {
            $this->transactions->update($refund->id, ['status' => PaymentTransaction::STATUS_FAILED, 'error' => mb_substr($e->getMessage(), 0, 500)]);
            log_message('error', 'Refund of order {number} failed: {message}', ['number' => $order->number, 'message' => $e->getMessage()]);

            throw OrderException::withErrors(['amount' => lang('Orders.refund.failed')]);
        }

        $this->transactions->update($refund->id, ['status' => PaymentTransaction::STATUS_REFUNDED, 'refunded_at' => Time::now()->toDateTimeString()]);
        $refund = $this->reload($refund->id);

        $order = $this->orderRefunded($order, $payment, $userId, $note);

        Events::trigger('order.refunded', $order, $refund, $userId);

        return $refund;
    }

    /**
     * Settles a refund whose result the gateway did not report, once staff
     * have checked it in the gateway: refunded (counts like any refund and
     * fires `order.refunded`) or failed (the amount can be refunded again).
     * Fires `order.refundResolved` for the audit log.
     *
     * @throws OrderException when the refund is not unsettled or not the order's
     */
    public function resolveRefund(Order $order, PaymentTransaction $refund, bool $refunded, ?int $userId): PaymentTransaction
    {
        if ($refund->order_id !== $order->id || ! $refund->isUnsettledRefund()) {
            throw OrderException::withErrors(['refund' => lang('Orders.refund.notPending')]);
        }

        $extra = $refunded ? ['refunded_at' => Time::now()->toDateTimeString()] : [];

        if (! $this->move($refund, $refunded ? PaymentTransaction::STATUS_REFUNDED : PaymentTransaction::STATUS_FAILED, $extra)) {
            throw OrderException::withErrors(['refund' => lang('Orders.refund.notPending')]);
        }

        $refund = $this->reload($refund->id);

        log_message('notice', 'Refund {id} of order {number} settled as {status} by user {user}.', [
            'id'     => $refund->id,
            'number' => $order->number,
            'status' => $refund->status,
            'user'   => (string) $userId,
        ]);

        Events::trigger('order.refundResolved', $order, $refund, $userId);

        if ($refunded) {
            $payment = $refund->parent_id !== null ? $this->transactions->find($refund->parent_id) : null;
            $order   = $payment instanceof PaymentTransaction ? $this->orderRefunded($order, $payment, $userId, $refund->note) : $order;

            Events::trigger('order.refunded', $order, $refund, $userId);
        }

        return $refund;
    }

    /**
     * @throws GatewayException
     */
    private function create(Order $order, PaymentMethod $method, OnlinePaymentDriverInterface $driver, string $returnUrl): string
    {
        $billing = $order->billing_address;
        $country = $billing['country_code'] ?? null;
        $payment = $driver->createPayment($method, new PaymentContext(
            orderPublicId: $order->public_id,
            orderNumber: $order->number,
            amountGross: $order->total_gross,
            email: $order->email,
            locale: $order->locale,
            returnUrl: $returnUrl,
            fullName: (string) ($billing['name'] ?? ''),
            countryCode: is_string($country) && $country !== '' ? $country : null,
            currency: $order->currency,
        ));

        $id = $this->transactions->insert([
            'order_id'            => $order->id,
            'type'                => PaymentTransaction::TYPE_PAYMENT,
            'payment_method_code' => $method->code,
            'driver'              => $method->driverCode(),
            'external_id'         => $payment->externalId,
            'reference'           => $payment->reference,
            'amount'              => $payment->amount,
            'currency'            => $payment->currency,
            'status'              => PaymentTransaction::STATUS_PENDING,
            'redirect_url'        => mb_substr($payment->redirectUrl, 0, 1000),
        ]);

        if ($id === false) {
            throw new GatewayException('The online payment could not be recorded: ' . implode(' ', $this->transactions->errors()));
        }

        return $payment->redirectUrl;
    }

    /**
     * Why the fetched state must not be applied, or null when it may.
     */
    private function mismatch(PaymentTransaction $transaction, GatewayPaymentStatus $status, Order $order): ?string
    {
        return match (true) {
            $status->externalId !== $transaction->external_id        => 'the gateway answered for another transaction',
            $status->amount !== $transaction->amount                 => 'amount ' . $status->amount . ' differs from ' . $transaction->amount,
            strtoupper($status->currency) !== $transaction->currency => 'currency ' . $status->currency . ' differs from ' . $transaction->currency,
            strtoupper($order->currency) !== $transaction->currency  => 'the order is in ' . $order->currency . ', not ' . $transaction->currency,
            $status->reference !== $transaction->reference           => 'reference differs',
            $transaction->amount !== $order->total_gross             => 'the order total changed to ' . $order->total_gross,
            default                                                  => null,
        };
    }

    /**
     * Moves a pending transaction to the status, once: false when another
     * request already moved it.
     *
     * @param array<string, mixed> $extra
     */
    private function move(PaymentTransaction $transaction, string $to, array $extra = []): bool
    {
        $this->db->table('payment_transactions')
            ->where('id', $transaction->id)
            ->where('status', PaymentTransaction::STATUS_PENDING)
            ->update(['status' => $to, 'updated_at' => Time::now()->toDateTimeString()] + $extra);

        return $this->db->affectedRows() === 1;
    }

    private function orderPaid(Order $order, PaymentTransaction $transaction): void
    {
        $order = $this->orders->find($order->id);
        assert($order instanceof Order);

        if (! in_array($order->paymentStatus(), [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
            log_message('critical', 'Order {number} was paid again online ({id}); refund the extra payment in the admin.', [
                'number' => $order->number,
                'id'     => $transaction->external_id,
            ]);

            return;
        }

        if ($order->isCancelled()) {
            log_message('critical', 'Cancelled order {number} was paid online ({id}); refund it in the admin.', [
                'number' => $order->number,
                'id'     => $transaction->external_id,
            ]);
        }

        try {
            (new OrderStatus())->markPaid($order, null, lang('Orders.online.paidNote', [(string) $transaction->external_id]));
        } catch (OrderException) {
            log_message('critical', 'Order {number}: online payment {id} is paid but the order could not be marked paid.', [
                'number' => $order->number,
                'id'     => $transaction->external_id,
            ]);
        }
    }

    /**
     * Once nothing is left of the payment that paid the order, the order is
     * refunded (and the Invoices domain issues the credit note).
     */
    private function orderRefunded(Order $order, PaymentTransaction $payment, ?int $userId, ?string $note): Order
    {
        $order   = $this->orders->find($order->id);
        $primary = $order instanceof Order ? $this->primaryPayment($order) : null;
        assert($order instanceof Order);

        if (! $primary instanceof PaymentTransaction || $primary->id !== $payment->id || $this->refundable($primary) > 0 || ! $order->isPaid()) {
            return $order;
        }

        try {
            return (new OrderStatus())->changePayment($order, PaymentStatus::Refunded, $userId, $note);
        } catch (OrderException) {
            return $order;
        }
    }

    private function lockOrder(int $orderId): void
    {
        $this->db->query('SELECT id FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable('orders')) . ' WHERE id = ? FOR UPDATE', [$orderId]);
    }

    private function reload(int $id): PaymentTransaction
    {
        $transaction = $this->transactions->find($id);
        assert($transaction instanceof PaymentTransaction);

        return $transaction;
    }

    /**
     * An amount as people read it, in the shop's currency.
     */
    private static function money(int $cents): string
    {
        helper('money');

        return format_money($cents);
    }
}
