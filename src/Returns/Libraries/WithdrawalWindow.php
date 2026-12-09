<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderHistoryEntry;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Models\WithdrawalModel;

/**
 * When and for what a consumer may withdraw from an order.
 *
 * The period (Returns::$withdrawalDays, 14 days) runs from delivery. The
 * shop knows delivery from the order history: the day the order was
 * completed, or else the day it was shipped plus Returns::$deliveryBufferDays
 * for the transit. Before shipping the goods have not arrived, so the
 * period has not started and withdrawal is open (the consumer may withdraw
 * before delivery too). The deadline is the end of the last day; one on a
 * day of rest moves to the next working day of the shop's calendar
 * (service('workingDayCalendar')).
 *
 * Made-to-measure lines (order_items.is_made_to_measure) are excluded, and
 * so are the pieces already in a withdrawal that was not rejected.
 *
 * @internal
 */
final readonly class WithdrawalWindow
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private ReturnsConfig $config;
    private WorkingDayCalendarInterface $calendar;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?ReturnsConfig $config = null, ?BaseConnection $db = null, ?WorkingDayCalendarInterface $calendar = null)
    {
        $this->config   = $config ?? config(ReturnsConfig::class);
        $this->db       = $db ?? db_connect();
        $this->calendar = $calendar ?? service('workingDayCalendar');
    }

    /**
     * End of the day $days after $start, moved from a day of rest to the
     * next working day of the given calendar (the shop's when none is).
     */
    public static function deadlineFrom(Time $start, int $days, ?WorkingDayCalendarInterface $calendar = null): Time
    {
        $calendar ??= service('workingDayCalendar');

        return $calendar->nextWorkingDay($start->addDays($days)->setHour(23)->setMinute(59)->setSecond(59));
    }

    /**
     * When the goods were delivered as far as the shop knows: the day the
     * order was completed, or else the shipped day plus the delivery
     * buffer. Null while neither happened.
     */
    public function deliveredAt(Order $order): ?Time
    {
        $rows = $this->db->table('order_status_history')
            ->select('to_status, created_at')
            ->where('order_id', $order->id)
            ->where('field', OrderHistoryEntry::FIELD_STATUS)
            ->whereIn('to_status', [Status::Shipped->value, Status::Completed->value])
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $dates = [];

        foreach ($rows as $row) {
            if ($row['created_at'] !== null) {
                $dates[(string) $row['to_status']] = (string) $row['created_at'];
            }
        }

        if (isset($dates[Status::Completed->value])) {
            return Time::parse($dates[Status::Completed->value]);
        }

        if (isset($dates[Status::Shipped->value])) {
            return Time::parse($dates[Status::Shipped->value])->addDays($this->config->deliveryBufferDays);
        }

        return null;
    }

    /**
     * The last moment to withdraw, or null while the period has not started.
     */
    public function deadline(Order $order): ?Time
    {
        $delivered = $this->deliveredAt($order);

        if (! $delivered instanceof Time) {
            return null;
        }

        return self::deadlineFrom($delivered, $this->config->withdrawalDays, $this->calendar);
    }

    /**
     * Whether the order may be withdrawn from now (any items aside).
     */
    public function isOpen(Order $order, ?Time $now = null): bool
    {
        if ($order->isCancelled()) {
            return false;
        }

        $deadline = $this->deadline($order);

        return ! $deadline instanceof Time || ! ($now ?? Time::now())->isAfter($deadline);
    }

    /**
     * Lines that may still be withdrawn, with how many pieces.
     *
     * @return list<array{item: OrderItem, quantity: int}>
     */
    public function eligibleItems(Order $order): array
    {
        $taken = [];

        foreach (model(WithdrawalModel::class, false)->forOrder($order->id) as $withdrawal) {
            if ($withdrawal->status() === WithdrawalStatus::Rejected) {
                continue;
            }

            foreach ($withdrawal->items as $line) {
                $id         = (int) $line['order_item_id'];
                $taken[$id] = ($taken[$id] ?? 0) + (int) $line['quantity'];
            }
        }

        $eligible = [];

        foreach (model(OrderItemModel::class, false)->forOrder($order->id) as $item) {
            $left = $item->quantity - ($taken[$item->id] ?? 0);

            if (! $item->is_made_to_measure && $left > 0) {
                $eligible[] = ['item' => $item, 'quantity' => $left];
            }
        }

        return $eligible;
    }

    /**
     * Whether any line of the order is made to measure.
     */
    public function hasMadeToMeasure(Order $order): bool
    {
        foreach (model(OrderItemModel::class, false)->forOrder($order->id) as $item) {
            if ($item->is_made_to_measure) {
                return true;
            }
        }

        return false;
    }

    /**
     * Open and with something left to withdraw.
     */
    public function canWithdraw(Order $order, ?Time $now = null): bool
    {
        return $this->isOpen($order, $now) && $this->eligibleItems($order) !== [];
    }

    /**
     * @return list<Withdrawal>
     */
    public function withdrawals(Order $order): array
    {
        return model(WithdrawalModel::class, false)->forOrder($order->id);
    }
}
