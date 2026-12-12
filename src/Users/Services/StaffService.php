<?php

declare(strict_types=1);

namespace IgniterShop\Users\Services;

use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Config\AuthGroups;
use IgniterShop\Users\Exceptions\StaffException;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use IgniterShop\Users\Models\UserModel;
use Throwable;

/**
 * Staff accounts: members of AuthGroups::STAFF_GROUPS.
 *
 * Guards: nobody changes their own group or deactivates themselves, and
 * the last active superadmin can't lose that group or be deactivated, so
 * the shop always has someone who can manage staff.
 *
 * Every change triggers an event for the audit log:
 * `staff.invited` (User, string $group), `staff.created` (User, string
 * $group), `staff.groupChanged` (User,
 * string $from, string $to), `staff.deactivated` (User),
 * `staff.activated` (User) and `staff.passwordResetForced` (User).
 *
 * @internal
 */
final readonly class StaffService
{
    private UserModel $users;

    public function __construct(?UserModel $users = null)
    {
        $this->users = $users ?? model(UserModel::class, false);
    }

    /**
     * Every staff member, deactivated ones included, in id order.
     *
     * @return list<User>
     */
    public function all(): array
    {
        return $this->users->findInGroups(AuthGroups::STAFF_GROUPS);
    }

    /**
     * A staff member, or null when the user is not staff.
     */
    public function find(int $id): ?User
    {
        $user = $this->users->findById($id);

        return $user instanceof User && self::isStaff($user) ? $user : null;
    }

    public static function isStaff(User $user): bool
    {
        return $user->inGroup(...AuthGroups::STAFF_GROUPS);
    }

    /**
     * The user's staff group, superadmin first.
     */
    public static function groupOf(User $user): ?string
    {
        return array_find(AuthGroups::STAFF_GROUPS, static fn (string $group): bool => $user->inGroup($group));
    }

    /**
     * Creates the account and queues the invite e-mail. The account gets a
     * random password and a forced reset, so the invitee logs in with the
     * link in the e-mail and then sets their own password.
     *
     * @throws StaffException
     */
    public function invite(string $email, string $group): User
    {
        $this->assertGroup($group);

        if ($this->users->findByCredentials(['email' => $email]) !== null) {
            throw StaffException::forEmailTaken();
        }

        $user = $this->transaction(function () use ($email, $group): User {
            $this->users->save(new User([
                'email'    => $email,
                'password' => bin2hex(random_bytes(32)),
                'active'   => true,
            ]));

            /** @var User $user */
            $user = $this->users->findById($this->users->getInsertID());
            $user->addGroup($group);
            $user->forcePasswordReset();

            return $user;
        });

        (new StaffInviteMailer())->queue($user);

        Events::trigger('staff.invited', $user, $group);

        return $user;
    }

    /**
     * Creates the account with the given password and a forced reset, so
     * the staff member replaces the password at the first login. Sends no
     * e-mail: this is how a new shop gets its first superadmin
     * (`php spark staff:create`), before anyone can invite.
     *
     * @throws StaffException
     */
    public function create(string $email, string $group, string $password): User
    {
        $this->assertGroup($group);

        if ($this->users->findByCredentials(['email' => $email]) !== null) {
            throw StaffException::forEmailTaken();
        }

        $user = $this->transaction(function () use ($email, $group, $password): User {
            $this->users->save(new User([
                'email'    => $email,
                'password' => $password,
                'active'   => true,
            ]));

            /** @var User $user */
            $user = $this->users->findById($this->users->getInsertID());
            $user->addGroup($group);
            $user->forcePasswordReset();

            return $user;
        });

        Events::trigger('staff.created', $user, $group);

        return $user;
    }

    /**
     * Moves a staff member to another staff group.
     *
     * @throws StaffException
     */
    public function changeGroup(User $actor, User $target, string $group): void
    {
        $this->assertGroup($group);
        $this->assertStaff($target);
        $this->assertNotSelf($actor, $target);

        $from = (string) self::groupOf($target);

        if ($from === $group) {
            return;
        }

        if ($from === AuthGroups::SUPERADMIN) {
            $this->assertNotLastSuperadmin($target);
        }

        $target->removeGroup(...AuthGroups::STAFF_GROUPS);
        $target->addGroup($group);

        Events::trigger('staff.groupChanged', $target, $from, $group);
    }

    /**
     * Bans the account: it can't log in, its login links (a pending invite
     * included) and a pending login code are deleted, and its sessions end
     * on the next request (Shield's session filter).
     *
     * @throws StaffException
     */
    public function deactivate(User $actor, User $target): void
    {
        $this->assertStaff($target);
        $this->assertNotSelf($actor, $target);

        if ($target->isBanned()) {
            return;
        }

        if ($target->inGroup(AuthGroups::SUPERADMIN)) {
            $this->assertNotLastSuperadmin($target);
        }

        $this->transaction(static function () use ($target): void {
            $target->ban(lang('Users.staff.banMessage'));

            // Login links, a pending invite and a pending login code stop working too
            $identities = model(UserIdentityModel::class, false);
            $identities->deleteIdentitiesByType($target, Session::ID_TYPE_MAGIC_LINK);
            $identities->deleteIdentitiesByType($target, Session::ID_TYPE_EMAIL_2FA);
        });

        Events::trigger('staff.deactivated', $target);
    }

    /**
     * @throws StaffException
     */
    public function activate(User $target): void
    {
        $this->assertStaff($target);

        if (! $target->isBanned()) {
            return;
        }

        $target->unBan();

        Events::trigger('staff.activated', $target);
    }

    /**
     * The staff member has to set a new password on their next request.
     *
     * @throws StaffException
     */
    public function forcePasswordReset(User $target): void
    {
        $this->assertStaff($target);

        $target->forcePasswordReset();

        Events::trigger('staff.passwordResetForced', $target);
    }

    /**
     * Superadmins who are not deactivated.
     */
    public function activeSuperadminCount(): int
    {
        return $this->users->countActiveInGroup(AuthGroups::SUPERADMIN);
    }

    /**
     * All or nothing; query errors throw (transException) inside the
     * outermost transaction only, like Core's RunsInTransaction.
     *
     * @template T
     *
     * @param Closure(): T $callback
     *
     * @return T
     */
    private function transaction(Closure $callback): mixed
    {
        $db        = db_connect();
        $outermost = $db->transDepth === 0;

        if ($outermost) {
            $db->transException(true);
        }

        $db->transBegin();

        try {
            $result = $callback();
            $db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        } finally {
            if ($outermost) {
                $db->transException(false);
            }
        }
    }

    private function assertNotLastSuperadmin(User $target): void
    {
        if (! $target->isBanned() && $this->activeSuperadminCount() <= 1) {
            throw StaffException::forLastSuperadmin();
        }
    }

    private function assertNotSelf(User $actor, User $target): void
    {
        if ((int) $actor->id === (int) $target->id) {
            throw StaffException::forSelf();
        }
    }

    private function assertStaff(User $user): void
    {
        if (! self::isStaff($user)) {
            throw StaffException::forNotStaff();
        }
    }

    private function assertGroup(string $group): void
    {
        if (! in_array($group, AuthGroups::STAFF_GROUPS, true)) {
            throw StaffException::forGroup();
        }
    }
}
