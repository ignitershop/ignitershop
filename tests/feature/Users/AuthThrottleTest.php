<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Core\Filters\AuthThrottle;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\RemoteAddress;

/**
 * The sign-in pages allow 10 requests a minute per client, and an IPv6
 * client cannot get more by rotating addresses within its /64.
 *
 * @internal
 */
final class AuthThrottleTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use RemoteAddress;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $this->resetRemoteAddress();
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    public function testTheSignInPagesUseThePlatformThrottle(): void
    {
        $filters = config('Filters');

        $this->assertSame(AuthThrottle::class, $filters->aliases['auth-throttle']);
        $this->assertArrayHasKey('auth-throttle', $filters->filters);
        $this->assertArrayNotHasKey('auth-rates', $filters->filters);
    }

    public function testRotatingIpv6AddressesInOneSlash64IsThrottled(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->fromAddress('2001:db8:1:2::' . dechex($i));
            $this->get('login')->assertOK();
        }

        $this->fromAddress('2001:db8:1:2::ff');
        $this->get('login')->assertStatus(429);

        // Another /64 is another client
        $this->fromAddress('2001:db8:1:3::1');
        $this->get('login')->assertOK();
    }
}
