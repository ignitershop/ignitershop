<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Services\PriceTiers;

/**
 * @internal
 */
final class PriceTiersTest extends CIUnitTestCase
{
    private const array TIERS = [['min' => 50, 'price' => 90], ['min' => 100, 'price' => 85]];

    public function testTheTierReachedByTheQuantityApplies(): void
    {
        $this->assertSame(96, PriceTiers::unitPrice(96, self::TIERS, 1));
        $this->assertSame(96, PriceTiers::unitPrice(96, self::TIERS, 49));
        $this->assertSame(90, PriceTiers::unitPrice(96, self::TIERS, 50));
        $this->assertSame(90, PriceTiers::unitPrice(96, self::TIERS, 99));
        $this->assertSame(85, PriceTiers::unitPrice(96, self::TIERS, 500));
        $this->assertSame(96, PriceTiers::unitPrice(96, [], 500));
    }

    public function testTheNextTierAboveAQuantity(): void
    {
        $this->assertSame(['min' => 50, 'price' => 90], PriceTiers::nextTier(self::TIERS, 10));
        $this->assertSame(['min' => 100, 'price' => 85], PriceTiers::nextTier(self::TIERS, 50));
        $this->assertNull(PriceTiers::nextTier(self::TIERS, 100));
    }
}
