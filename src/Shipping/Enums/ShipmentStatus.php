<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Enums;

/**
 * Where a shipment is, the same for every carrier. A carrier maps its own
 * status codes onto these.
 */
enum ShipmentStatus: string
{
    /**
     * The carrier has the data, not the parcel.
     */
    case Created = 'created';

    /**
     * The carrier has the parcel and it is on its way.
     */
    case InTransit = 'in_transit';

    /**
     * Waiting at the pickup point.
     */
    case ReadyForPickup = 'ready_for_pickup';

    case Delivered = 'delivered';

    /**
     * On its way back to the sender.
     */
    case Returning = 'returning';

    case Returned  = 'returned';
    case Cancelled = 'cancelled';

    /**
     * A status the carrier's mapping does not know.
     */
    case Unknown = 'unknown';

    /**
     * Final statuses are no longer polled.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Returned, self::Cancelled], true);
    }

    /**
     * Whether the carrier has the parcel and it goes to the customer.
     */
    public function isOnTheWay(): bool
    {
        return in_array($this, [self::InTransit, self::ReadyForPickup], true);
    }

    public function label(): string
    {
        return lang('Shipping.shipmentStatus.' . $this->value);
    }
}
