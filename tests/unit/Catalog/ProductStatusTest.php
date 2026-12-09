<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Enums\ProductStatus;

/**
 * @internal
 */
final class ProductStatusTest extends CIUnitTestCase
{
    public function testBadgeColourPerStatus(): void
    {
        $this->assertSame('bg-yellow-lt', ProductStatus::Draft->badge());
        $this->assertSame('bg-green-lt', ProductStatus::Active->badge());
        $this->assertSame('bg-secondary-lt', ProductStatus::Archived->badge());
    }
}
