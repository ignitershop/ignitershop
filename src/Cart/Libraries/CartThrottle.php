<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Core\Libraries\ClientAddress;

/**
 * Limits changes of cart items (adding, quantity changes, removing) to
 * Cart::$itemChanges per Cart::$itemChangeSeconds, separately per IP
 * address and per session, so scripts cannot flood the carts table or
 * probe stock levels.
 *
 * @internal
 */
final class CartThrottle
{
    public static function allow(string $ipAddress, string $sessionId): bool
    {
        $config    = config(CartConfig::class);
        $throttler = service('throttler');
        $allowed   = $throttler->check('cart-ip-' . ClientAddress::key($ipAddress), $config->itemChanges, $config->itemChangeSeconds);

        // Both buckets take a token on every change.
        if ($sessionId !== '' && $throttler->check('cart-session-' . md5($sessionId), $config->itemChanges, $config->itemChangeSeconds) === false) {
            $allowed = false;
        }

        if (! $allowed) {
            log_message('warning', 'Cart: item changes throttled for {ip}', ['ip' => $ipAddress]);
        }

        return $allowed;
    }
}
