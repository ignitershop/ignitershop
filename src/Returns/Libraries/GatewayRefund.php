<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Services\OnlinePayments;

/**
 * The refund box on a withdrawal or complaint in the admin: refunds
 * through the gateway the order was paid with (OnlinePayments::refund),
 * recorded in `payment_transactions` and the audit log with a note
 * naming the withdrawal or complaint.
 *
 * @internal
 */
final readonly class GatewayRefund
{
    public function __construct(private ?OnlinePayments $payments = null)
    {
    }

    /**
     * What the form needs, or null when the order has nothing to refund
     * through a gateway.
     *
     * @param int|null $suggested amount to prefill (e.g. the withdrawn items), capped at what is left
     *
     * @return array{payment: PaymentTransaction, refundable: int, suggested: int}|null
     */
    public function form(Order $order, ?int $suggested = null): ?array
    {
        $payments = $this->payments();
        $payment  = $payments->primaryPayment($order);

        if (! $payment instanceof PaymentTransaction) {
            return null;
        }

        $refundable = $payments->refundable($payment);

        if ($refundable < 1) {
            return null;
        }

        return [
            'payment'    => $payment,
            'refundable' => $refundable,
            'suggested'  => $suggested !== null && $suggested > 0 ? min($suggested, $refundable) : $refundable,
        ];
    }

    /**
     * Refunds from the posted form (amount in euros, confirm).
     *
     * @param array<array-key, mixed> $post
     * @param string                  $note what the refund is for, e.g. the complaint number
     *
     * @return array<string, string> errors; empty when refunded
     */
    public function handle(Order $order, array $post, string $note, ?int $userId): array
    {
        $amount = is_string($post['amount'] ?? null) ? trim($post['amount']) : '';

        if (($post['confirm'] ?? null) !== '1') {
            return ['confirm' => lang('Returns.refund.confirmRequired')];
        }

        if (! Money::isValidEuros($amount)) {
            return ['amount' => lang('Returns.refund.amountFormat')];
        }

        $payment = $this->payments()->primaryPayment($order);

        if (! $payment instanceof PaymentTransaction) {
            return ['amount' => lang('Orders.refund.notRefundable')];
        }

        try {
            $this->payments()->refund($order, $payment, Money::toCents($amount), $userId, $note);
        } catch (OrderException $e) {
            return $e->getErrors();
        }

        return [];
    }

    private function payments(): OnlinePayments
    {
        return $this->payments ?? new OnlinePayments();
    }
}
