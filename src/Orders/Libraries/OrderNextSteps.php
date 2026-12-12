<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\I18n\Time;
use IgniterShop\Core\Contracts\WorkingDayCalendarInterface;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Payments\Services\PaymentService;

/**
 * "What happens next" on the order page: shown while the order is not
 * shipped (pending or processing). It carries the expected dispatch date,
 * the shop's working days after the order was placed (the shop's
 * WorkingDayCalendarInterface), and the made-to-order text of Orders ›
 * Settings when it is set. No date while the dispatch time is not set, while
 * a prepayment is still to arrive (the clock starts with the payment) or
 * when the date has already passed: a date the shop no longer keeps is not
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
     * @return array{awaitingPayment: bool, days: int|null, date: Time|null, note: string}|null
     */
    public function forOrder(Order $order, ?Time $now = null): ?array
    {
        if (! in_array($order->status(), [Status::Pending, Status::Processing], true)) {
            return null;
        }

        $config          = $this->config ?? OrdersConfig::current();
        $days            = $config->shipWithinWorkingDays !== null && $config->shipWithinWorkingDays > 0 ? $config->shipWithinWorkingDays : null;
        $awaitingPayment = $order->awaitsPayment() && ($this->payments ?? new PaymentService())->requiresPrepayment($order->payment_method_code);
        $date            = null;

        if ($days !== null && ! $awaitingPayment) {
            $date = $this->calendar->addWorkingDays($order->placed_at, $days);
            $now ??= Time::now($date->getTimezone());

            if ($date->toDateString() < $now->toDateString()) {
                $date = null;
            }
        }

        return ['awaitingPayment' => $awaitingPayment, 'days' => $days, 'date' => $date, 'note' => trim($config->madeToOrderNote)];
    }
}
