<?php

declare(strict_types=1);

namespace Tests\Support\Drivers;

use IgniterShop\Shipping\Drivers\Pickup;

/**
 * Implements the interface, but cannot be built without arguments.
 */
final class ShippingDriverWithArguments extends Pickup
{
    public function __construct(public string $required)
    {
    }
}
