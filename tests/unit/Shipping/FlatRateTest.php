<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * @internal
 */
final class FlatRateTest extends CIUnitTestCase
{
    private FlatRate $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FlatRate();
    }

    public function testChargesPriceBelowFreeThreshold(): void
    {
        $method = $this->method(490, 6000);

        $this->assertSame(490, $this->driver->priceGross($method, new CartSummary(5999, 1000, 1, 'SK')));
    }

    public function testIsFreeFromThreshold(): void
    {
        $method = $this->method(490, 6000);

        $this->assertSame(0, $this->driver->priceGross($method, new CartSummary(6000, 1000, 1, 'SK')));
        $this->assertSame(0, $this->driver->priceGross($method, new CartSummary(12000, 1000, 1, 'SK')));
    }

    public function testWithoutThresholdAlwaysCharges(): void
    {
        $method = $this->method(490, null);

        $this->assertSame(490, $this->driver->priceGross($method, new CartSummary(1_000_000, 1000, 1)));
    }

    public function testLeavesConstraintsToTheMethod(): void
    {
        // Countries and weight are columns of the method, checked by
        // ShippingService for every driver (ShippingMethod::acceptsCart()).
        $method = $this->method(490, null);

        $this->assertTrue($this->driver->isAvailable($method, new CartSummary(1000, 999_999, 1, 'CZ')));
    }

    public function testRequiresAddress(): void
    {
        $this->assertTrue($this->driver->requiresAddress());
    }

    private function method(int $price, ?int $freeFrom): ShippingMethod
    {
        return new ShippingMethod([
            'code'            => 'courier',
            'driver'          => FlatRate::CODE,
            'price_gross'     => $price,
            'free_from_gross' => $freeFrom,
            'is_active'       => true,
        ]);
    }
}
