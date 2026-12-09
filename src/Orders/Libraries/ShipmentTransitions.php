<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Orders\Enums\Status;
use IgniterShop\Shipping\Enums\ShipmentStatus;

/**
 * What a shipment status means for its order, the same for every carrier:
 *
 * - in transit or ready for pickup: the order is shipped
 * - delivered: the order is completed (the withdrawal period in Returns
 *   counts from that date)
 * - created, returning, returned, cancelled, unknown: no change, the staff
 *   decide (the status shows on the order)
 *
 * @internal
 */
final class ShipmentTransitions
{
    /**
     * The order status the shipment status leads to, or null for none.
     */
    public static function orderStatus(ShipmentStatus $status): ?Status
    {
        if ($status === ShipmentStatus::Delivered) {
            return Status::Completed;
        }

        return $status->isOnTheWay() ? Status::Shipped : null;
    }

    /**
     * The status of a manual shipment (no carrier to ask) for its order's
     * status: delivered when completed, in transit when shipped, cancelled
     * when cancelled, else created.
     */
    public static function manualStatus(Status $order): ShipmentStatus
    {
        return match ($order) {
            Status::Completed => ShipmentStatus::Delivered,
            Status::Shipped   => ShipmentStatus::InTransit,
            Status::Cancelled => ShipmentStatus::Cancelled,
            default           => ShipmentStatus::Created,
        };
    }

    /**
     * The order statuses to step through, in order, to get from $from to
     * $to (pending → processing → shipped → completed); empty when the
     * order is already there or past it, or cancelled.
     *
     * @return list<Status>
     */
    public static function path(Status $from, Status $to): array
    {
        $chain = [Status::Pending, Status::Processing, Status::Shipped, Status::Completed];
        $start = array_search($from, $chain, true);
        $end   = array_search($to, $chain, true);

        if ($start === false || $end === false || $end <= $start) {
            return [];
        }

        return array_values(array_slice($chain, $start + 1, $end - $start));
    }
}
