<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Filters;
use IgniterShop\Core\Config\CsrfExempt;

/**
 * @internal
 */
final class CsrfExemptTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        BaseConfig::$override = true;

        parent::tearDown();
    }

    public function testTheGlobalCsrfFilterSkipsExactlyTheConfiguredPaths(): void
    {
        /** @var array{except: list<string>} $csrf */
        $csrf = config(Filters::class)->globals['before']['csrf'];

        $this->assertSame(config(CsrfExempt::class)->paths, $csrf['except']);
        $this->assertContains('payments/notify/*', $csrf['except']);
    }

    public function testThePlatformExemptsNoFormAndNoAdminPath(): void
    {
        // Without any Registrar: only what the platform itself lists
        BaseConfig::$override = false;
        $paths                = (new CsrfExempt())->paths;
        BaseConfig::$override = true;

        $this->assertSame([
            'health',
            'sitemap.xml',
            'robots.txt',
            'feeds/*',
            'payments/notify/*',
            'files/*',
            'cart/unsubscribe/*',
            'wishlist/unsubscribe/*',
        ], $paths);
    }
}
