<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

/**
 * Limits the sign-in e-mails anyone can trigger without being logged in,
 * per recipient address, not per client IP, so one address cannot be
 * flooded from many IPs and the shop's mail quota is not spent on it:
 *
 * - login links: one per Auth::$authMailCooldown seconds and
 *   Auth::$authMailDailyLimit a day;
 * - account activation codes: one per Auth::$activationMailCooldown
 *   seconds and Auth::$activationMailDailyLimit a day.
 *
 * The kinds are counted apart, so codes requested for an address do not
 * hold back a login link to it, or the other way round. The callers
 * answer the same way whether a mail was sent or not.
 *
 * @internal
 */
final class AuthMailThrottle
{
    /**
     * Whether a login link to this address may be sent now. Counts it if so.
     */
    public function allow(string $email): bool
    {
        return $this->check('auth-mail-', $email, (int) setting('Auth.authMailCooldown'), (int) setting('Auth.authMailDailyLimit'));
    }

    /**
     * Whether an activation code to this address may be sent now. Counts it if so.
     */
    public function allowActivationCode(string $email): bool
    {
        return $this->check('activation-mail-', $email, (int) setting('Auth.activationMailCooldown'), (int) setting('Auth.activationMailDailyLimit'));
    }

    /**
     * Whether a guest account link to this address may be sent now. Counts
     * it if so. Counted apart from login links and activation codes, with
     * the cooldown and daily limit of the login links.
     */
    public function allowGuestAccount(string $email): bool
    {
        return $this->check('guest-account-mail-', $email, (int) setting('Auth.authMailCooldown'), (int) setting('Auth.authMailDailyLimit'));
    }

    private function check(string $prefix, string $email, int $cooldown, int $dailyLimit): bool
    {
        $key       = $prefix . hash('sha256', strtolower(trim($email)));
        $throttler = service('throttler');

        if (! $throttler->check($key . '-cooldown', 1, max(1, $cooldown))) {
            return false;
        }

        return $throttler->check($key . '-daily', max(1, $dailyLimit), DAY);
    }
}
