<?php

declare(strict_types=1);

namespace Tests\Support\Reviews;

use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OrderStatus;

/**
 * Orders to review. Needs CartFixtures and OrderFixtures.
 */
trait ReviewFixtures
{
    /**
     * A placed order of two products, moved to the given status.
     */
    protected function orderOfTwo(Status $status = Status::Shipped): Order
    {
        $this->seedShop();
        // Unique per call: a test places several orders, and a repeated SKU
        // is refused by the catalogue
        $suffix = bin2hex(random_bytes(6));
        $first  = $this->makeVariant('REVIEW-A-' . $suffix, 1990);
        $second = $this->makeVariant('REVIEW-B-' . $suffix, 2990);
        // A customer of its own per order, so consent is per order here
        $order = $this->placeOrder([$first => 1, $second => 2], ['email' => 'review-' . random_int(100000, 999999) . '@example.com']);

        return $this->moveTo($order, $status);
    }

    protected function moveTo(Order $order, Status $status): Order
    {
        $statuses = new OrderStatus();

        foreach ([Status::Processing, Status::Shipped, Status::Completed] as $step) {
            if ($order->status() === $status || $status === Status::Pending) {
                break;
            }

            $statuses->change($order, $step);
            $order = model(OrderModel::class, false)->find($order->id);
            assert($order instanceof Order);
        }

        return $order;
    }

    /**
     * Moves the order's "sent" history back in time, as if it was sent
     * $days days ago.
     */
    protected function sentDaysAgo(Order $order, int $days): void
    {
        db_connect()->table('order_status_history')
            ->where('order_id', $order->id)
            ->update(['created_at' => Time::now()->subDays($days)->toDateTimeString()]);
    }
}
