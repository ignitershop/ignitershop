<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * A shipping driver prices a shipping method for a cart. Drivers are
 * registered by code in `Config\Shipping::$drivers` (code => class); the
 * `driver` column of `shipping_methods` stores that code, never the class
 * name, so a driver class can move without touching any shop's data. Give
 * the driver a `CODE` constant: lowercase letters, digits, "_" and "-", at
 * most 50 characters, stable for good. Drivers must have a constructor without
 * required arguments and must not call out in it.
 */
interface ShippingDriverInterface
{
    /**
     * The name in the admin (already translated).
     */
    public function label(): string;

    /**
     * Whether the method can be offered for this cart, beyond the generic
     * constraints of the method (order value, weight, countries), which
     * ShippingService checks before asking the driver.
     */
    public function isAvailable(ShippingMethod $method, CartSummary $cart): bool;

    /**
     * Price in gross cents, honouring `free_from_gross`.
     */
    public function priceGross(ShippingMethod $method, CartSummary $cart): int;

    /**
     * Whether checkout must ask for a shipping address.
     */
    public function requiresAddress(): bool;
}
