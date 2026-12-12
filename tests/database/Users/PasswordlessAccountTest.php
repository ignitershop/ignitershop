<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Libraries\PasswordlessAccount;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\PasswordService;

/**
 * The mark of an account made without a password goes when a password is set.
 *
 * @internal
 */
final class PasswordlessAccountTest extends DatabaseTestCase
{
    public function testSettingAPasswordClearsTheMark(): void
    {
        $user = $this->markedUser();

        (new PasswordService())->set($user, 'Trieda-Lipa-4821-x');

        $this->assertFalse(PasswordlessAccount::is($user));
    }

    public function testChangingAPasswordClearsTheMark(): void
    {
        $user = $this->markedUser();

        (new PasswordService())->change($user, 'Trieda-Lipa-4821-x');

        $this->assertFalse(PasswordlessAccount::is($user));
    }

    public function testTheProofOfTheAddressExpires(): void
    {
        $this->assertFalse(PasswordlessAccount::recentlyProven());

        PasswordlessAccount::addressProven();
        $this->assertTrue(PasswordlessAccount::recentlyProven());

        session()->set('passwordless_proven_until', time() - 1);
        $this->assertFalse(PasswordlessAccount::recentlyProven());
    }

    private function markedUser(): User
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => 'jana@example.com', 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        PasswordlessAccount::mark($user);
        $this->assertTrue(PasswordlessAccount::is($user));

        return $user;
    }
}
