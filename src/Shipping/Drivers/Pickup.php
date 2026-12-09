<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Drivers;

use IgniterShop\Shipping\Contracts\ShippingDriverInterface;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * Personal pickup: always free and needs no shipping address.
 */
class Pickup implements ShippingDriverInterface
{
    /**
     * Stored in the `driver` column; never change it.
     */
    public const string CODE = 'pickup';

    public function label(): string
    {
        return lang('Shipping.drivers.pickup');
    }

    public function isAvailable(ShippingMethod $method, CartSummary $cart): bool
    {
        return true;
    }

    public function priceGross(ShippingMethod $method, CartSummary $cart): int
    {
        return 0;
    }

    public function requiresAddress(): bool
    {
        return false;
    }
}
