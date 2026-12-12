<?php

declare(strict_types=1);

namespace IgniterShop\Users\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Config\Dev;
use IgniterShop\Users\Models\UserModel;
use Override;

/**
 * Development-only users (Dev::$users), to sign in as from the login page.
 *
 * Run by `app:init`, or alone with
 * `php spark db:seed "IgniterShop\Users\Database\Seeds\DevUsersSeeder"`.
 * Idempotent: creates the missing ones and leaves an existing account with
 * a dev address alone, except that a dev account from before the address got
 * a top-level domain (`customer@localhost`) is renamed
 * (`customer@localhost.test`). It never grants groups to an account it did
 * not create: someone who registered `superadmin@<dev host>` first stays a
 * customer, with a warning in the log. All accounts share one password.
 * Seeds nothing unless dev login is enabled (development on the Dev::$host
 * base URL).
 */
class DevUsersSeeder extends Seeder
{
    public const PASSWORD = 'password123';

    #[Override]
    public function run(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $userModel = model(UserModel::class);
        $dev       = config(Dev::class);

        foreach ($dev->users as $username => $groups) {
            $email    = $dev->email($username);
            $existing = $userModel->findByCredentials(['email' => $email]);

            // Older installs seeded `<name>@localhost`, which no customer record accepts
            $legacy = $username . '@' . $dev->host;

            if ($existing === null && $legacy !== $email) {
                $existing = $this->rename($userModel, $legacy, $email, $groups);
            }

            if ($existing !== null) {
                if (! $existing->inGroup(...$groups)) {
                    log_message('warning', 'Dev users: {email} exists outside its dev groups, left as it is', ['email' => $email]);
                }

                continue;
            }

            $userModel->save(new User([
                'username' => $username,
                'email'    => $email,
                'password' => self::PASSWORD,
                'active'   => true,
            ]));

            $userModel->findById($userModel->getInsertID())?->addGroup(...$groups);
        }
    }

    /**
     * Gives a dev account that still has the old, dotless address its new
     * one, when it is in its dev groups. Another account is left alone.
     *
     * @param list<string> $groups
     */
    private function rename(UserModel $userModel, string $legacy, string $email, array $groups): ?User
    {
        $user = $userModel->findByCredentials(['email' => $legacy]);

        if (! $user instanceof User || ! $user->inGroup(...$groups)) {
            return null;
        }

        $user->email = $email;
        $userModel->save($user);

        return $userModel->findById($user->id);
    }

    /**
     * Whether to seed at all (dev login enabled).
     */
    protected function enabled(): bool
    {
        return dev_login_enabled();
    }
}
