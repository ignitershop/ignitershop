<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\PasswordService;

/**
 * @internal
 */
final class PasswordServiceTest extends DatabaseTestCase
{
    public function testSettingAPasswordClearsTheResetAndFiresTheEvent(): void
    {
        $staff = $this->user('staff@example.com', 'admin');
        $staff->forcePasswordReset();
        $fired    = [];
        $listener = static function (User $user) use (&$fired): void {
            $fired[] = (int) $user->id;
        };
        Events::on('user.passwordSet', $listener);

        try {
            (new PasswordService())->set($staff, 'Trieda-Lipa-4821-nova');
        } finally {
            Events::removeListener('user.passwordSet', $listener);
        }

        $this->assertSame([(int) $staff->id], $fired);
        $this->assertFalse($staff->requiresPasswordReset());

        $saved = model(UserModel::class, false)->findById($staff->id);
        $this->assertInstanceOf(User::class, $saved);
        $this->assertTrue(service('passwords')->verify('Trieda-Lipa-4821-nova', (string) $saved->password_hash));
        $this->seeInDatabase('audit_logs', ['action' => 'user.passwordSet', 'subject_type' => 'user', 'subject_id' => $staff->id, 'user_id' => $staff->id]);
    }

    public function testACustomersNewPasswordIsNotAudited(): void
    {
        $customer = $this->user('customer@example.com', 'customer');
        $customer->forcePasswordReset();

        (new PasswordService())->set($customer, 'Trieda-Lipa-4821-nova');

        $this->assertFalse($customer->requiresPasswordReset());
        $this->dontSeeInDatabase('audit_logs', ['action' => 'user.passwordSet']);
    }

    private function user(string $email, string $group): User
    {
        $users = model(UserModel::class, false);
        $users->save(new User(['email' => $email, 'password' => 'Trieda-Lipa-4821', 'active' => 1]));

        $user = $users->findById($users->getInsertID());
        $this->assertInstanceOf(User::class, $user);
        $user->addGroup($group);

        return $user;
    }
}
