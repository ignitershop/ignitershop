<?php

declare(strict_types=1);

namespace Tests\Unit\Testing;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Testing\PublicApi;

/**
 * @internal
 */
final class PublicApiTest extends CIUnitTestCase
{
    public function testReportsTheInternalClassesAPackageUses(): void
    {
        $directory = dirname(__DIR__, 2) . '/_support/PublicApi';

        $this->assertSame(
            [$directory . '/UsesInternal.php:8 IgniterShop\Cart\Services\CartService'],
            PublicApi::violations($directory, 'Tests\Support\\'),
        );
    }

    public function testThePackagesOwnInternalsAreAllowed(): void
    {
        $this->assertSame([], PublicApi::violations(dirname(__DIR__, 2) . '/_support/PublicApi', 'IgniterShop\Cart\\'));
    }
}
