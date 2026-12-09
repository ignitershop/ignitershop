<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Libraries\StockReference;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderHistoryEntry;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Models\OrderHistoryModel;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;

/**
 * The only place an order's status or payment status changes.
 *
 * Status: pending → processing → shipped → completed, and anything not
 * final → cancelled (Status::next()). Cancelling puts back the stock the
 * order took. Payment status is separate: pending → paid or failed,
 * failed → paid or pending, paid → refunded.
 *
 * Every change locks the order row, re-reads its current status, writes
 * a history row and, after the commit, fires an event:
 * `order.statusChanged` (Order, Status $from, Status $to) or
 * `order.paymentStatusChanged` (Order, PaymentStatus $from, PaymentStatus $to).
 *
 * @internal
 */
final readonly class OrderStatus
{
    use RunsInTransaction;

    /**
     * @var array<string, list<PaymentStatus>>
     */
    private const array PAYMENT_TRANSITIONS = [
        'pending'  => [PaymentStatus::Paid, PaymentStatus::Failed],
        'failed'   => [PaymentStatus::Paid, PaymentStatus::Pending],
        'paid'     => [PaymentStatus::Refunded],
        'refunded' => [],
    ];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private OrderModel $orders;
    private OrderItemModel $items;
    private OrderHistoryModel $history;
    private StockService $stock;

    public function __construct()
    {
        $this->db      = db_connect();
        $this->orders  = model(OrderModel::class, false);
        $this->items   = model(OrderItemModel::class, false);
        $this->history = model(OrderHistoryModel::class, false);
        $this->stock   = new StockService($this->db);
    }

    /**
     * Payment statuses an order may change to from the given one.
     *
     * @return list<PaymentStatus>
     */
    public static function nextPaymentStatuses(PaymentStatus $from): array
    {
        return self::PAYMENT_TRANSITIONS[$from->value] ?? [];
    }

    /**
     * Changes the order's status.
     *
     * @param int|null $userId the staff member making the change, null for the system
     *
     * @throws OrderException when the transition is not allowed
     */
    public function change(Order $order, Status $to, ?int $userId = null, ?string $note = null): Order
    {
        $from = $this->transaction($this->db, function () use ($order, $to, $userId, $note): Status {
            $from = Status::from($this->lockedValue($order->id, 'status'));

            if (! $from->canChangeTo($to)) {
                throw OrderException::forTransition($from->label(), $to->label());
            }

            $this->orders->update($order->id, ['status' => $to->value]);

            if ($to === Status::Cancelled) {
                $this->returnStock($order, $userId);
            }

            $this->record($order->id, OrderHistoryEntry::FIELD_STATUS, $from->value, $to->value, $userId, $note);

            return $from;
        });

        $order = $this->reload($order->id);

        Events::trigger('order.statusChanged', $order, $from, $to);

        return $order;
    }

    /**
     * Changes the status of several orders (bulk action of the admin list).
     * Each order goes through change() on its own; an order that may not
     * go to the status, or no longer exists, is skipped.
     *
     * @param list<int> $orderIds
     *
     * @return array{changed: int, skipped: int}
     */
    public function changeMany(array $orderIds, Status $to, ?int $userId = null, ?string $note = null): array
    {
        $changed = 0;
        $skipped = 0;

        foreach (array_values(array_unique($orderIds)) as $orderId) {
            $order = $this->orders->find($orderId);

            if (! $order instanceof Order || ! $order->status()->canChangeTo($to)) {
                $skipped++;

                continue;
            }

            try {
                $this->change($order, $to, $userId, $note);
                $changed++;
            } catch (OrderException) {
                $skipped++;
            }
        }

        return ['changed' => $changed, 'skipped' => $skipped];
    }

    /**
     * Cancels the order and puts its stock back.
     *
     * @throws OrderException when the order is already completed or cancelled
     */
    public function cancel(Order $order, ?int $userId = null, ?string $note = null): Order
    {
        return $this->change($order, Status::Cancelled, $userId, $note);
    }

    /**
     * Cancels an order by the system because it was never paid, and puts
     * its stock back. Under the row lock the order must still be pending
     * with its payment pending or failed, so a payment or a staff action
     * that got there first wins.
     *
     * @return Order|null the cancelled order, null when it was left as it is
     */
    public function cancelUnpaid(Order $order, ?string $note = null): ?Order
    {
        $cancelled = $this->transaction($this->db, function () use ($order, $note): bool {
            $payment = PaymentStatus::from($this->lockedValue($order->id, 'payment_status'));
            $from    = Status::from($this->lockedValue($order->id, 'status'));

            if ($from !== Status::Pending || ! in_array($payment, [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
                return false;
            }

            $this->orders->update($order->id, ['status' => Status::Cancelled->value]);
            $this->returnStock($order, null);
            $this->record($order->id, OrderHistoryEntry::FIELD_STATUS, $from->value, Status::Cancelled->value, null, $note);

            return true;
        });

        if (! $cancelled) {
            return null;
        }

        $order = $this->reload($order->id);

        Events::trigger('order.statusChanged', $order, Status::Pending, Status::Cancelled);

        return $order;
    }

    /**
     * Changes the order's payment status. Marking it paid also marks its
     * pending payment paid.
     *
     * @throws OrderException when the transition is not allowed
     */
    public function changePayment(Order $order, PaymentStatus $to, ?int $userId = null, ?string $note = null): Order
    {
        $from = $this->transaction($this->db, function () use ($order, $to, $userId, $note): PaymentStatus {
            $from = PaymentStatus::from($this->lockedValue($order->id, 'payment_status'));

            if (! in_array($to, self::nextPaymentStatuses($from), true)) {
                throw OrderException::forPayment();
            }

            $this->orders->update($order->id, ['payment_status' => $to->value]);
            $this->updatePayments($order->id, $from, $to);
            $this->record($order->id, OrderHistoryEntry::FIELD_PAYMENT_STATUS, $from->value, $to->value, $userId, $note);

            return $from;
        });

        $order = $this->reload($order->id);

        Events::trigger('order.paymentStatusChanged', $order, $from, $to);

        return $order;
    }

    /**
     * @throws OrderException when the payment is not pending or failed
     */
    public function markPaid(Order $order, ?int $userId = null, ?string $note = null): Order
    {
        return $this->changePayment($order, PaymentStatus::Paid, $userId, $note);
    }

    /**
     * Marks each order paid where its payment status allows it (pending or
     * failed) and skips the others.
     *
     * @param list<int> $orderIds
     *
     * @return array{changed: int, skipped: int}
     */
    public function markPaidMany(array $orderIds, ?int $userId = null, ?string $note = null): array
    {
        $changed = 0;
        $skipped = 0;

        foreach (array_values(array_unique($orderIds)) as $orderId) {
            $order = $this->orders->find($orderId);

            if (! $order instanceof Order || ! in_array(PaymentStatus::Paid, self::nextPaymentStatuses($order->paymentStatus()), true)) {
                $skipped++;

                continue;
            }

            try {
                $this->markPaid($order, $userId, $note);
                $changed++;
            } catch (OrderException) {
                $skipped++;
            }
        }

        return ['changed' => $changed, 'skipped' => $skipped];
    }

    /**
     * The column's current value, with the order row locked until commit.
     */
    private function lockedValue(int $orderId, string $column): string
    {
        $result = $this->db->query(
            'SELECT ' . $this->db->escapeIdentifiers($column) . ' AS value FROM '
            . $this->db->escapeIdentifiers($this->db->prefixTable('orders')) . ' WHERE id = ? FOR UPDATE',
            [$orderId],
        );
        $row = $result instanceof BaseResult ? $result->getRowArray() : null;

        if ($row === null) {
            throw OrderException::withErrors(['order' => lang('Orders.errors.notFound')]);
        }

        return (string) $row['value'];
    }

    /**
     * Puts back the pieces placing took from stock, once: the lines are
     * marked so a second call returns nothing. A deleted variant has
     * nothing to return to. Each return is a stock movement
     * (StockReason::OrderCancelled) pointing at the order.
     */
    private function returnStock(Order $order, ?int $userId): void
    {
        $reference = StockReference::order($order->id, $order->number);

        foreach ($this->items->forOrder($order->id) as $item) {
            if (! $item->stock_deducted) {
                continue;
            }

            if ($item->variant_id !== null) {
                $this->stock->adjust($item->variant_id, $item->quantity, StockReason::OrderCancelled, $reference, null, $userId);
            }

            $this->items->update($item->id, ['stock_deducted' => 0]);
        }
    }

    private function updatePayments(int $orderId, PaymentStatus $from, PaymentStatus $to): void
    {
        $matching = match ($to) {
            PaymentStatus::Paid     => [PaymentStatus::Pending->value, PaymentStatus::Authorized->value, PaymentStatus::Failed->value],
            PaymentStatus::Refunded => [PaymentStatus::Paid->value],
            default                 => [$from->value],
        };

        $this->db->table('payments')
            ->where('order_id', $orderId)
            ->where('type', Payment::TYPE_PAYMENT)
            ->whereIn('status', $matching)
            ->update(['status' => $to->value, 'updated_at' => Time::now()->toDateTimeString()]);
    }

    private function record(int $orderId, string $field, string $from, string $to, ?int $userId, ?string $note): void
    {
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;

        $this->history->insert([
            'order_id'    => $orderId,
            'field'       => $field,
            'from_status' => $from,
            'to_status'   => $to,
            'note'        => $note,
            'user_id'     => $userId,
        ]);
    }

    private function reload(int $orderId): Order
    {
        $order = $this->orders->find($orderId);
        assert($order instanceof Order);

        return $order;
    }
}
