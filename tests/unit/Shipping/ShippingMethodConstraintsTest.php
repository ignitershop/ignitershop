<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Entities\ShippingMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class ShippingMethodConstraintsTest extends CIUnitTestCase
{
    public function testWithoutConstraintsEveryCartIsAccepted(): void
    {
        $method = $this->method([]);

        $this->assertTrue($method->acceptsCart(new CartSummary(0, 0, 0)));
        $this->assertTrue($method->acceptsCart(new CartSummary(10_000_000, 500_000, 40, 'DE')));
        $this->assertNull($method->countries());
    }

    /**
     * @param array<string, mixed> $constraints
     */
    #[DataProvider('provideConstraints')]
    public function testConstraints(array $constraints, CartSummary $cart, bool $accepted): void
    {
        $this->assertSame($accepted, $this->method($constraints)->acceptsCart($cart));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, CartSummary, bool}>
     */
    public static function provideConstraints(): iterable
    {
        yield 'below the minimum order' => [['min_order_gross' => 2000], new CartSummary(1999, 0, 1), false];

        yield 'at the minimum order' => [['min_order_gross' => 2000], new CartSummary(2000, 0, 1), true];

        yield 'at the maximum order' => [['max_order_gross' => 50000], new CartSummary(50000, 0, 1), true];

        yield 'above the maximum order' => [['max_order_gross' => 50000], new CartSummary(50001, 0, 1), false];

        yield 'at the maximum weight' => [['max_weight_g' => 5000], new CartSummary(1000, 5000, 1), true];

        yield 'above the maximum weight' => [['max_weight_g' => 5000], new CartSummary(1000, 5001, 1), false];

        yield 'a country it ships to' => [['countries' => ['SK', 'CZ']], new CartSummary(1000, 0, 1, 'CZ'), true];

        yield 'a country it does not ship to' => [['countries' => ['SK']], new CartSummary(1000, 0, 1, 'AT'), false];

        // Address not known yet: offer it, checkout quotes again with the country.
        yield 'an unknown country' => [['countries' => ['SK']], new CartSummary(1000, 0, 1), true];

        yield 'an empty country list ships anywhere' => [['countries' => []], new CartSummary(1000, 0, 1, 'AT'), true];
    }

    public function testTheCountryIsSkippedWhenTheDriverNeedsNoAddress(): void
    {
        $method = $this->method(['countries' => ['SK'], 'max_weight_g' => 5000]);

        $this->assertFalse($method->acceptsCart(new CartSummary(1000, 0, 1, 'AT')));
        $this->assertTrue($method->acceptsCart(new CartSummary(1000, 0, 1, 'AT'), checkCountry: false));
        // Only the country: the other constraints still hold.
        $this->assertFalse($method->acceptsCart(new CartSummary(1000, 5001, 1, 'SK'), checkCountry: false));
    }

    public function testCountriesComeFromJson(): void
    {
        $method = new ShippingMethod();
        $method->injectRawData(['code' => 'courier', 'countries' => '["SK","CZ"]', 'max_weight_g' => '3000']);

        $this->assertSame(['SK', 'CZ'], $method->countries());
        $this->assertSame(3000, $method->maxWeightGrams());
        $this->assertNull($method->minOrderGross());
    }

    /**
     * @param array<string, mixed> $constraints
     */
    private function method(array $constraints): ShippingMethod
    {
        return new ShippingMethod([
            'code'        => 'courier',
            'driver'      => FlatRate::CODE,
            'price_gross' => 490,
            'is_active'   => true,
            ...$constraints,
        ]);
    }
}
