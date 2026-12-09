<?php

declare(strict_types=1);

namespace Tests\Feature\App;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;

/**
 * @internal
 */
final class ForcePasswordResetTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use FeatureTestTrait;

    public function testUserFlaggedForAResetIsSentToSetAPassword(): void
    {
        $users = model(UserModel::class);
        $user  = new User(['username' => 'flagged', 'email' => 'flagged@example.com', 'password' => 'secret-password-123', 'active' => true]);
        $users->save($user);

        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        // A customer: staff would first be stopped by their 2FA action
        $user->addGroup('customer');
        $user->forcePasswordReset();

        $result = $this->actingAs($user)->get('account');

        $result->assertRedirectTo(url_to('password-set'));
    }

    public function testUserWithoutAPasswordIdentityIsLetThrough(): void
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addGroup('admin');

        $this->actingAs($user)->get('admin')->assertOK();
    }
}
