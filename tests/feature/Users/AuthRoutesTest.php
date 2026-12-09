<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Config\Auth;
use IgniterShop\Users\Config\AuthGroups;

/**
 * @internal
 */
final class AuthRoutesTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    public function testLoginPageRenders(): void
    {
        $this->get('login')->assertOK();
    }

    public function testRegisterPageRenders(): void
    {
        $this->get('register')->assertOK();
    }

    public function testShieldUsesModuleConfig(): void
    {
        $this->assertInstanceOf(Auth::class, config('Auth'));
        $this->assertInstanceOf(AuthGroups::class, config('AuthGroups'));
        $this->assertSame(10, config('Auth')->minimumPasswordLength);
    }

    public function testNewUsersBecomeCustomers(): void
    {
        $this->assertSame('customer', config('AuthGroups')->defaultGroup);
    }
}
