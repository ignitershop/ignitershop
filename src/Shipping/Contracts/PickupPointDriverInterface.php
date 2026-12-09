<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

/**
 * A driver whose parcels go to a pickup point (a parcel shop or a box)
 * that the customer chooses at checkout. Its carrier must implement
 * PickupPointProviderInterface: it renders the picker and validates the
 * point. Checkout stores the point on the cart, and an order cannot be
 * placed with such a method until a point of this carrier is chosen for
 * it.
 */
interface PickupPointDriverInterface extends CarrierDriverInterface
{
}
