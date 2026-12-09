<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Config;

use IgniterShop\Checkout\Filters\CheckoutThrottle;

/**
 * Adds the domain's filter alias. Only `aliases` is returned, never
 * `globals` or `filters`, so the app's global filters stay as they are;
 * the filter is put on the route itself.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'checkout-throttle' => CheckoutThrottle::class,
            ],
        ];
    }
}
