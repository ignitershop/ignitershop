<?php

declare(strict_types=1);

namespace IgniterShop\Orders\ViewModels;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Services\OrderStatus;

/**
 * The action buttons of the admin order detail: one per status and
 * payment status the order may change to now, cancelling on its own.
 * The next step of the fulfilment is the primary action; marking the
 * order paid is primary only when no step is left and the order is not
 * cancelled. The OrderStatus service still checks every change when it
 * is posted.
 */
final readonly class OrderActions
{
    /**
     * @param list<Status>        $statuses forward steps, cancelling excluded
     * @param list<PaymentStatus> $payments
     */
    public function __construct(
        public array $statuses,
        public array $payments,
        public bool $canCancel,
        public PaymentStatus|Status|null $primary,
    ) {
    }

    public static function for(Order $order): self
    {
        $next     = $order->status()->next();
        $statuses = array_values(array_filter($next, static fn (Status $status): bool => $status !== Status::Cancelled));
        $payments = OrderStatus::nextPaymentStatuses($order->paymentStatus());
        $paidNext = $order->status() !== Status::Cancelled && in_array(PaymentStatus::Paid, $payments, true);
        $primary  = $statuses[0] ?? ($paidNext ? PaymentStatus::Paid : null);

        return new self($statuses, $payments, in_array(Status::Cancelled, $next, true), $primary);
    }

    public function isEmpty(): bool
    {
        return $this->statuses === [] && $this->payments === [] && ! $this->canCancel;
    }

    public function isPrimary(PaymentStatus|Status $to): bool
    {
        return $this->primary === $to;
    }
}
