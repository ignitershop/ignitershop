<?php

declare(strict_types=1);

namespace Tests\Support\Account;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Authentication\Passwords\PwnedValidator;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\Mock\MockCache;
use IgniterShop\Users\Config\Auth;
use IgniterShop\Users\Models\UserModel;

/**
 * Signed-in customers for the account tests. For classes extending
 * IgniterShop\Testing\DatabaseTestCase that use FeatureTestTrait.
 */
trait AccountFixtures
{
    protected string $password = 'Trieda-Lipa-4821';

    /**
     * An activated user with an e-mail/password identity.
     */
    protected function makeCustomerUser(?string $email = null): User
    {
        $users = model(UserModel::class, false);
        $user  = new User([
            'email'    => $email ?? 'customer' . random_int(1, 999_999_999) . '@example.com',
            'password' => $this->password,
            'active'   => 1,
        ]);

        $users->save($user);
        $saved = $users->findById($users->getInsertID());
        $this->assertInstanceOf(User::class, $saved);

        return $saved;
    }

    /**
     * Shield's password validators without Have I Been Pwned (no network
     * in tests), and a fresh rate limit.
     */
    protected function setUpAccountServices(): void
    {
        $config                     = clone config(Auth::class);
        $config->passwordValidators = array_values(array_filter(
            $config->passwordValidators,
            static fn (string $validator): bool => $validator !== PwnedValidator::class,
        ));

        Services::injectMock('passwords', new Passwords($config));
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDownAccountServices(): void
    {
        auth()->logout();
        Services::resetSingle('passwords');
        Services::resetSingle('cache');
        Services::resetSingle('throttler');
    }

    /**
     * @param array<string, string> $data
     *
     * @return array<string, string>
     */
    protected function withCsrf(array $data = []): array
    {
        return $data + [csrf_token() => csrf_hash()];
    }
}
