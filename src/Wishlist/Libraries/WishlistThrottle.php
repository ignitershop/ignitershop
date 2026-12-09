<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Libraries;

use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;

/**
 * Limits wishlist changes to Wishlist::$changes per
 * Wishlist::$changeSeconds, separately per IP address and per session, so
 * scripts cannot flood the lists or skew the insights.
 *
 * @internal
 */
final class WishlistThrottle
{
    public static function allow(string $ipAddress, string $sessionId): bool
    {
        $config    = config(WishlistConfig::class);
        $throttler = service('throttler');
        $allowed   = $throttler->check('wishlist-ip-' . ClientAddress::key($ipAddress), $config->changes, $config->changeSeconds);

        // Both buckets take a token on every change.
        if ($sessionId !== '' && $throttler->check('wishlist-session-' . md5($sessionId), $config->changes, $config->changeSeconds) === false) {
            $allowed = false;
        }

        if (! $allowed) {
            log_message('warning', 'Wishlist: changes throttled for {ip}', ['ip' => $ipAddress]);
        }

        return $allowed;
    }
}
