<?php

declare(strict_types=1);

namespace Tests\Unit\Cart;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Cart\Libraries\StockPolicy;

/**
 * @internal
 */
final class StockPolicyTest extends CIUnitTestCase
{
    public function testMaxQuantity(): void
    {
        $this->assertSame(StockPolicy::MAX_QUANTITY, StockPolicy::maxQuantity(false, false, 0));
        $this->assertSame(StockPolicy::MAX_QUANTITY, StockPolicy::maxQuantity(true, true, -5));
        $this->assertSame(3, StockPolicy::maxQuantity(true, false, 3));
        $this->assertSame(0, StockPolicy::maxQuantity(true, false, -2));
        $this->assertSame(StockPolicy::MAX_QUANTITY, StockPolicy::maxQuantity(true, false, StockPolicy::MAX_QUANTITY + 500));
    }

    public function testMadeToOrderIsNotLimitedByStock(): void
    {
        $this->assertSame(StockPolicy::MAX_QUANTITY, StockPolicy::maxQuantity(true, false, 0, true));
        $this->assertSame(StockPolicy::MAX_QUANTITY, StockPolicy::maxQuantity(true, false, -3, true));
    }
}
