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
 *
 * @internal
 */
final class PasswordlessAccount
{
    public const string IDENTITY_TYPE = 'passwordless';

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
    }
}
