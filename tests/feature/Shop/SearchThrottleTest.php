<?php

declare(strict_types=1);

namespace Tests\Feature\Shop;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\RemoteAddress;

/**
 * The search page and the live results share one rate limit per IP address.
 *
 * @internal
 */
final class SearchThrottleTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use RemoteAddress;

    protected function setUp(): void
    {
        parent::setUp();

        config(SearchConfig::class)->requestsPerMinute = 2;
    }

    protected function tearDown(): void
    {
        Factories::reset('config');
        $this->resetRemoteAddress();

        parent::tearDown();
    }

    public function testSearchesAreRateLimitedPerAddress(): void
    {
        $this->get('search?q=mug')->assertOK();
        $this->get('search/suggest?q=mug')->assertOK();

        foreach (['search?q=mug', 'search/suggest?q=mug'] as $uri) {
            $result = $this->get($uri);

            $result->assertStatus(429);
            $result->assertHeader('Retry-After', '60');
            $result->assertSee(lang('Shop.search.throttled'));
        }
    }

    public function testAnIpv6ClientIsCountedByItsSlash64(): void
    {
        $this->fromAddress('2001:db8:1:2::1');
        $this->get('search?q=mug')->assertOK();
        $this->fromAddress('2001:db8:1:2::2');
        $this->get('search?q=mug')->assertOK();

        // A new address in the same /64 is the same client
        $this->fromAddress('2001:db8:1:2:abcd::3');
        $this->get('search?q=mug')->assertStatus(429);

        // Another /64 is another client
        $this->fromAddress('2001:db8:1:3::1');
        $this->get('search?q=mug')->assertOK();
    }
}
