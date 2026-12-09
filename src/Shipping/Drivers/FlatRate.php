<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Drivers;

use IgniterShop\Shipping\Contracts\CarrierDriverInterface;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * One price per order, free from `free_from_gross` upwards.
 *
 * Countries, weight and order value limits are columns of the method,
 * checked by ShippingService for every driver (ShippingMethod::acceptsCart()).
 *
 * Parcels go with the manual carrier (staff type the tracking number); a
 * carrier integration's driver extends this and names its own carrier.
 */
class FlatRate implements CarrierDriverInterface
{
    /**
     * Stored in the `driver` column; never change it.
     */
    public const string CODE = 'flat_rate';

    public function label(): string
    {
        return lang('Shipping.drivers.flatRate');
    }

    public function carrier(): string
    {
        return ManualCarrier::CODE;
    }

    public function isAvailable(ShippingMethod $method, CartSummary $cart): bool
    {
        return true;
    }

    public function priceGross(ShippingMethod $method, CartSummary $cart): int
    {
        $freeFrom = $method->freeFromGross();

        if ($freeFrom !== null && $cart->subtotalGross >= $freeFrom) {
            return 0;
        }

        return $method->priceGross();
    }

    public function requiresAddress(): bool
    {
        return true;
    }
}
