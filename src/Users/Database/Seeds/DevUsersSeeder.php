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
 * a dev address alone. It never grants groups to an account it did not
 * create: someone who registered `superadmin@<dev host>` first stays a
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
            $email    = $username . '@' . $dev->host;
            $existing = $userModel->findByCredentials(['email' => $email]);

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
     * Whether to seed at all (dev login enabled).
     */
    protected function enabled(): bool
    {
        return dev_login_enabled();
    }
}
