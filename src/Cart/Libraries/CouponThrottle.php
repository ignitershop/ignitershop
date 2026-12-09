<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Core\Libraries\ClientAddress;

/**
 * Limits coupon code attempts (Cart::$couponAttempts per
 * Cart::$couponAttemptSeconds), separately per IP address and per session,
 * so codes cannot be guessed by brute force from one address, nor by one
 * visitor switching addresses.
 *
 * @internal
 */
final class CouponThrottle
{
    public static function allow(string $ipAddress, string $sessionId): bool
    {
        $config    = config(CartConfig::class);
        $throttler = service('throttler');
        $allowed   = $throttler->check('coupon-ip-' . ClientAddress::key($ipAddress), $config->couponAttempts, $config->couponAttemptSeconds);

        // Both buckets take a token on every attempt.
        if ($sessionId !== '' && $throttler->check('coupon-session-' . md5($sessionId), $config->couponAttempts, $config->couponAttemptSeconds) === false) {
            $allowed = false;
        }

        if (! $allowed) {
            log_message('warning', 'Cart: coupon attempts throttled for {ip}', ['ip' => $ipAddress]);
        }

        return $allowed;
    }
}
