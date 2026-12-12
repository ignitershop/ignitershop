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
 * order paid is primary when no step is left and the order is not
 * cancelled, and also for a prepaid order (bank transfer, online payment)
 * that is not paid yet: the work starts after the payment, so processing
 * stays a secondary step. The OrderStatus service still checks every change when it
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

    /**
     * @param bool $prepaid the order's payment method is paid before the goods are sent
     */
    public static function for(Order $order, bool $prepaid = false): self
    {
        $next     = $order->status()->next();
        $statuses = array_values(array_filter($next, static fn (Status $status): bool => $status !== Status::Cancelled));
        $payments = OrderStatus::nextPaymentStatuses($order->paymentStatus());
        $paidNext = $order->status() !== Status::Cancelled && in_array(PaymentStatus::Paid, $payments, true);
        $primary  = $statuses[0] ?? ($paidNext ? PaymentStatus::Paid : null);

        if ($prepaid && $paidNext && $order->awaitsPayment()) {
            $primary = PaymentStatus::Paid;
        }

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
