<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

/**
 * A driver whose parcels a carrier moves. The carrier (a key of
 * `Config\Shipping::$carriers`) creates the shipments of orders shipped
 * with the method, prints their labels and reports their status. A driver
 * without a carrier (personal pickup) has no shipments.
 */
interface CarrierDriverInterface extends ShippingDriverInterface
{
    /**
     * Code of the carrier, e.g. "manual".
     */
    public function carrier(): string;
}
