<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

/**
 * Limits the sign-in e-mails anyone can trigger without being logged in
 * (a login link, an account activation code) per recipient address, not
 * per client IP: at most one mail per Auth::$authMailCooldown seconds and
 * Auth::$authMailDailyLimit mails a day. So one address cannot be flooded
 * from many IPs, and the shop's mail quota is not spent on it.
 *
 * The callers answer the same way whether a mail was sent or not.
 *
 * @internal
 */
final class AuthMailThrottle
{
    /**
     * Whether a mail to this address may be sent now. Counts it if so.
     */
    public function allow(string $email): bool
    {
        $key       = 'auth-mail-' . hash('sha256', strtolower(trim($email)));
        $throttler = service('throttler');

        if (! $throttler->check($key . '-cooldown', 1, max(1, (int) setting('Auth.authMailCooldown')))) {
            return false;
        }

        return $throttler->check($key . '-daily', max(1, (int) setting('Auth.authMailDailyLimit')), DAY);
    }
}
