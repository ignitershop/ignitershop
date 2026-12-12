<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;

/**
 * Marks an account made without a password (created from a guest order):
 * its stored password is random and nobody knows it, so the account page lets
 * its owner choose a first password without asking for the current one. The
 * mark is an identity row of its own type and goes when a password is set.
 * Choosing that first password needs no current one, but only soon after the
 * address was proven in this session (addressProven()).
 *
 * @internal
 */
final class PasswordlessAccount
{
    public const string IDENTITY_TYPE = 'passwordless';

    /**
     * Seconds after the address was proven (the account was created from the
     * mailed link, or a login link was used) in which the first password may
     * be chosen without the current one.
     */
    public const int WINDOW = 15 * MINUTE;

    private const string SESSION_KEY = 'passwordless_proven';

    /**
     * Notes in this session that the user's address was just proven. It
     * counts for that user only.
     */
    public static function addressProven(User $user): void
    {
        session()->set(self::SESSION_KEY, ['user' => (int) $user->id, 'until' => time() + self::WINDOW]);
    }

    /**
     * Whether this user's address was proven recently in this session.
     */
    public static function recentlyProven(User $user): bool
    {
        $proof = session()->get(self::SESSION_KEY);

        return is_array($proof)
            && ($proof['user'] ?? null) === (int) $user->id
            && is_int($proof['until'] ?? null)
            && $proof['until'] >= time();
    }

    public static function mark(User $user): void
    {
        model(UserIdentityModel::class, false)->insert([
            'user_id' => $user->id,
            'type'    => self::IDENTITY_TYPE,
            'secret'  => (string) $user->id,
        ]);
    }

    public static function is(User $user): bool
    {
        return model(UserIdentityModel::class, false)->getIdentityByType($user, self::IDENTITY_TYPE) !== null;
    }

    public static function clear(User $user): void
    {
        model(UserIdentityModel::class, false)->deleteIdentitiesByType($user, self::IDENTITY_TYPE);
        session()->remove(self::SESSION_KEY);
    }
}
