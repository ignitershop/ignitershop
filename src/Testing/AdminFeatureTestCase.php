<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Users\Models\UserModel;

/**
 * Base for feature tests of admin screens: signs users in and posts forms
 * with a valid CSRF token (CSRF is a global filter).
 */
abstract class AdminFeatureTestCase extends DatabaseTestCase
{
    use AuthenticationTesting;
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // actingAs() keeps the user in the shared auth service between tests
        auth()->logout();
    }

    protected function tearDown(): void
    {
        // Don't leave a signed-in user behind for the next test class
        auth()->logout();

        parent::tearDown();
    }

    protected function userInGroup(string $group): User
    {
        /** @var User $user */
        $user = fake(UserModel::class);
        $user->addGroup($group);

        return $user;
    }

    protected function admin(): User
    {
        return $this->userInGroup('admin');
    }

    /**
     * Posts a form as the user, with the CSRF token the form would carry.
     *
     * @param array<string, mixed> $data
     */
    protected function postAs(User $user, string $uri, array $data = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        // The security service reads the session token when it is created.
        Services::resetSingle('security');

        return $this->actingAs($user)
            ->withSession([$tokenName => $hash])
            ->post($uri, [...$data, $tokenName => $hash]);
    }
}
