<?php

declare(strict_types=1);

namespace Tests\Feature\Checkout;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * The checkout form's background POSTs (shipping and payment methods,
 * pickup point, contact) are rate limited per IP address and route.
 *
 * @internal
 */
final class CheckoutUpdateThrottleTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        config(CheckoutConfig::class)->updatesPerMinute = 2;
    }

    protected function tearDown(): void
    {
        Factories::reset('config');

        parent::tearDown();
    }

    public function testBackgroundPostsAreRateLimitedPerAddressAndRoute(): void
    {
        foreach (['checkout/methods', 'checkout/pickup-point', 'checkout/contact'] as $uri) {
            for ($i = 0; $i < 2; $i++) {
                $this->assertNotSame(429, $this->post($uri, $this->csrf())->response()->getStatusCode(), $uri);
            }

            $result = $this->post($uri, $this->csrf());

            $result->assertStatus(429);
            $result->assertHeader('Retry-After', '60');
            $result->assertSee(lang('Checkout.tooManyUpdates'));
        }
    }

    public function testOrderAttemptsKeepTheirOwnLimit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('checkout/methods', $this->csrf());
        }

        $this->assertNotSame(429, $this->post('checkout', $this->csrf())->response()->getStatusCode());
    }

    /**
     * @return array<string, string>
     */
    private function csrf(): array
    {
        return [csrf_token() => csrf_hash()];
    }
}
