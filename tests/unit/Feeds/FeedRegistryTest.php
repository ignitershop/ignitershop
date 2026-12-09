<?php

declare(strict_types=1);

namespace Tests\Unit\Feeds;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Drivers\GoogleMerchantFeed;
use IgniterShop\Feeds\Libraries\FeedRegistry;
use InvalidArgumentException;
use stdClass;

/**
 * @internal
 */
final class FeedRegistryTest extends CIUnitTestCase
{
    public function testEnabledFeedsAndTheirDrivers(): void
    {
        $registry = $this->registry();

        $this->assertSame(['google', 'paused', 'broken'], $registry->ids());
        $this->assertSame(['google', 'broken'], $registry->enabledIds());
        $this->assertFalse($registry->isEnabled('paused'));
        $this->assertFalse($registry->isEnabled('unknown'));
        $this->assertInstanceOf(GoogleMerchantFeed::class, $registry->driver('google'));
        $this->assertSame('application/xml; charset=UTF-8', $registry->driver('google')->contentType());
    }

    public function testAClassThatIsNoFeedIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->registry()->driver('broken');
    }

    public function testATokenIsComparedExactly(): void
    {
        $registry = $this->registry();

        $this->assertTrue($registry->allows('paused', null));
        $this->assertFalse($registry->allows('google', null));
        $this->assertFalse($registry->allows('google', ''));
        $this->assertFalse($registry->allows('google', 'secret-tok'));
        $this->assertFalse($registry->allows('google', ['secret-token']));
        $this->assertTrue($registry->allows('google', 'secret-token'));
    }

    public function testTheUrlCarriesTheToken(): void
    {
        $registry = $this->registry();

        $this->assertSame(site_url('feeds/google.xml') . '?token=secret-token', $registry->url('google'));
        $this->assertSame(site_url('feeds/paused.xml'), $registry->url('paused'));
    }

    public function testIdsAreUrlSafe(): void
    {
        $this->assertTrue(FeedRegistry::isValidId('google-sk'));
        $this->assertFalse(FeedRegistry::isValidId('../google'));
        $this->assertFalse(FeedRegistry::isValidId('Google'));
        $this->assertFalse(FeedRegistry::isValidId(''));
    }

    private function registry(): FeedRegistry
    {
        $config        = new Feeds();
        $config->feeds = [
            'google' => ['class' => GoogleMerchantFeed::class, 'enabled' => true, 'token' => 'secret-token'],
            'paused' => ['class' => GoogleMerchantFeed::class, 'enabled' => false, 'token' => ''],
            'broken' => ['class' => stdClass::class, 'enabled' => true, 'token' => ''],
            'Bad ID' => ['class' => GoogleMerchantFeed::class, 'enabled' => true, 'token' => ''],
        ];

        return new FeedRegistry($config);
    }
}
