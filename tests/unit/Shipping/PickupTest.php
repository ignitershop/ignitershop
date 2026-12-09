<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * @internal
 */
final class PickupTest extends CIUnitTestCase
{
    public function testIsFreeAvailableAndNeedsNoAddress(): void
    {
        $driver = new Pickup();
        // A price on the row must not leak into pickup.
        $method = new ShippingMethod(['code' => 'pickup', 'driver' => Pickup::class, 'price_gross' => 300]);
        $cart   = new CartSummary(100, 50_000, 3, 'CZ');

        $this->assertTrue($driver->isAvailable($method, $cart));
        $this->assertSame(0, $driver->priceGross($method, $cart));
        $this->assertFalse($driver->requiresAddress());
    }
}
