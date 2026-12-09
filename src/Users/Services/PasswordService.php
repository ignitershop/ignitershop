<?php

declare(strict_types=1);

namespace IgniterShop\Users\Services;

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Users\Models\UserModel;

/**
 * A user setting a new password after a forced reset: an invited staff
 * member, or anyone a superadmin asked to change their password. Fires
 * `user.passwordSet` (User) for the audit log.
 *
 * The caller validates the password (Shield's password rules).
 *
 * @internal
 */
final readonly class PasswordService
{
    public const string EVENT = 'user.passwordSet';

    private UserModel $users;

    public function __construct(?UserModel $users = null)
    {
        $this->users = $users ?? model(UserModel::class, false);
    }

    /**
     * Stores the new password and clears the pending forced reset.
     */
    public function set(User $user, string $password): void
    {
        $user->setPassword($password);
        $this->users->save($user);
        $user->undoForcePasswordReset();

        Events::trigger(self::EVENT, $user);
    }
}
