<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

use IgniterShop\Shipping\Enums\CarrierFeature;

/**
 * A carrier: a company (or a manual process) that moves parcels. Carriers
 * are registered by code in `Config\Shipping::$carriers` (a carrier integration
 * adds its own from its Registrar); shipping drivers name the carrier they
 * belong to (CarrierDriverInterface).
 *
 * A carrier usually also implements ShipmentProviderInterface (shipments,
 * labels, tracking) and, when customers pick pickup points,
 * PickupPointProviderInterface. Implementations must have a constructor
 * without required arguments and must not call out in it.
 */
interface CarrierInterface
{
    /**
     * Short, stable code stored with shipments and pickup points, e.g.
     * "manual": lowercase letters, digits, "_" and "-", at most 32
     * characters, equal to its key in `Config\Shipping::$carriers`.
     */
    public function code(): string;

    /**
     * Name for the staff and customers, in the current locale.
     */
    public function name(): string;

    public function supports(CarrierFeature $feature): bool;
}
