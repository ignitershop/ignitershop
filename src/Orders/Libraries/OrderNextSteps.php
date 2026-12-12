<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderHistoryEntry;
use IgniterShop\Orders\Entities\OrderItem;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Payments\Services\PaymentService;

/**
 * "What happens next" on the order page: shown while the order is not
 * shipped (pending or processing). It carries the expected dispatch date,
 * the shop's working days after the order was placed (the shop's
 * WorkingDayCalendarInterface), and the made-to-order text of Orders ›
 * Settings when it is set. The days are the largest lead time among the
 * order's made-to-order lines (kept on the line when it was placed), the
 * shop-wide dispatch time for a line without one. No date while there are no
 * days to count, while a prepayment is still to arrive (the clock starts with
 * the payment) or when the date has already passed: a date the shop no longer
 * keeps is not
 * promised.
 *
 * @internal
 */
final readonly class OrderNextSteps
{
    private WorkingDayCalendarInterface $calendar;

    public function __construct(private ?OrdersConfig $config = null, ?WorkingDayCalendarInterface $calendar = null, private ?PaymentService $payments = null)
    {
        $this->calendar = $calendar ?? service('workingDayCalendar');
    }

    /**
     * Null when the order is shipped, completed or cancelled.
     *
     * @param list<OrderItem>|null $items the order's lines when the caller has them loaded
     *
     * @return array{awaitingPayment: bool, days: int|null, date: Time|null, note: string}|null
     */
    public function forOrder(Order $order, ?Time $now = null, ?array $items = null): ?array
    {
        if (! in_array($order->status(), [Status::Pending, Status::Processing], true)) {
            return null;
        }

        $config          = $this->config ?? OrdersConfig::current();
        $days            = $this->workingDays($items ?? model(OrderItemModel::class, false)->forOrder($order->id), $config);
        $awaitingPayment = $order->awaitsPayment() && ($this->payments ?? new PaymentService())->requiresPrepayment($order->payment_method_code);
        $date            = null;

        if ($days !== null && ! $awaitingPayment) {
            $date = $this->calendar->addWorkingDays($this->countedFrom($order), $days);
            $now ??= Time::now($date->getTimezone());

            if ($date->toDateString() < $now->toDateString()) {
                $date = null;
            }
        }

        return ['awaitingPayment' => $awaitingPayment, 'days' => $days, 'date' => $date, 'note' => trim($config->madeToOrderNote)];
    }

    /**
     * The working days to dispatch: the largest of the order's lines, where
     * a line counts its own lead time (made-to-order lines, as of the
     * order) or, without one, the shop-wide dispatch time. Null when no
     * line has a number to count with, so no date.
     */
    /**
     * @param list<OrderItem> $items
     */
    private function workingDays(array $items, OrdersConfig $config): ?int
    {
        $shop = $config->shipWithinWorkingDays !== null && $config->shipWithinWorkingDays > 0 ? $config->shipWithinWorkingDays : null;
        $days = [];

        foreach ($items as $item) {
            $own    = $item->lead_time_days ?? 0;
            $days[] = $own > 0 ? $own : ($shop ?? 0);
        }

        $longest = $days === [] ? ($shop ?? 0) : max($days);

        return $longest > 0 ? $longest : null;
    }

    /**
     * The day the working days are counted from: the day of the order, and
     * for a method paid in advance the moment the payment arrived (the
     * latest "paid" entry of the order's history; the order's day when
     * there is none). Counting starts on the next working day, with no
     * cutoff time: an order placed on a Friday evening counts from Monday.
     */
    private function countedFrom(Order $order): Time
    {
        if (! ($this->payments ?? new PaymentService())->requiresPrepayment($order->payment_method_code)) {
            return $order->placed_at;
        }

        $row = db_connect()->table('order_status_history')
            ->select('created_at')
            ->where('order_id', $order->id)
            ->where('field', OrderHistoryEntry::FIELD_PAYMENT_STATUS)
            ->where('to_status', PaymentStatus::Paid->value)
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();

        return is_array($row) && $row['created_at'] !== null ? Time::parse((string) $row['created_at']) : $order->placed_at;
    }
}
