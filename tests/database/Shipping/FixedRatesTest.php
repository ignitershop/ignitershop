<?php

declare(strict_types=1);

namespace Tests\Database\Shipping;

use CodeIgniter\Config\Factories;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Data\FixedRate;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\Pickup;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Services\ShippingService;
use IgniterShop\Testing\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Shipping\FakeHomeDriver;

/**
 * What the shop may tell search engines about its shipping prices.
 *
 * @internal
 */
final class FixedRatesTest extends DatabaseTestCase
{
    protected $seed = ShippingMethodSeeder::class;

    public function testSeededCourierIsStatedPickupIsNot(): void
    {
        $rates = (new ShippingService())->fixedRates('SK');

        $this->assertCount(1, $rates);
        $this->assertSame('SK', $rates[0]->countryCode);
        $this->assertSame(490, $rates[0]->priceGross);
        $this->assertSame(6000, $rates[0]->freeFromGross);
    }

    public function testMethodsWithoutCountriesAreStatedForTheHomeCountryOnly(): void
    {
        $this->method('anywhere', ['countries' => null, 'price_gross' => 700]);

        $this->assertSame([['SK', 490, 6000], ['SK', 700, null]], $this->plain($this->sorted((new ShippingService())->fixedRates('SK'))));
    }

    public function testMethodsWithoutCountriesAreLeftOutWithoutAHomeCountry(): void
    {
        $this->method('anywhere', ['countries' => null]);

        $this->assertSame([['SK', 490, 6000]], $this->plain((new ShippingService())->fixedRates('')));
    }

    public function testCountryListIsUsedAsIs(): void
    {
        $this->method('nordic', ['countries' => '["SE","NO"]', 'price_gross' => 900]);

        $countries = array_map(static fn (FixedRate $rate): string => $rate->countryCode, (new ShippingService())->fixedRates(''));

        $this->assertSame(['SK', 'SE', 'NO'], $countries);
    }

    public function testCountriesTheCheckoutDoesNotOfferAreLeftOut(): void
    {
        $this->method('nordic', ['countries' => '["SE","NO","SK"]', 'price_gross' => 900]);
        $this->method('anywhere', ['countries' => null, 'price_gross' => 700]);

        $service = new ShippingService();

        $this->assertSame([['SK', 490, 6000], ['SK', 900, null], ['SK', 700, null]], $this->plain($service->fixedRates('SK', ['SK'])));
        $this->assertSame([['SE', 900, null], ['NO', 900, null]], $this->plain($service->fixedRates('SK', ['SE', 'NO'])));
        // The home country is not offered: a method that ships anywhere has no country left
        $this->assertSame([['SE', 900, null]], $this->plain($service->fixedRates('SK', ['SE'])));
        $this->assertSame([], $service->fixedRates('SK', []));
    }

    public function testInvalidCountryCodesAreDropped(): void
    {
        $this->method('odd', ['countries' => '["SK","Slovakia","X",""]', 'price_gross' => 100]);

        $this->assertSame([['SK', 490, 6000], ['SK', 100, null]], $this->plain((new ShippingService())->fixedRates('')));
    }

    public function testInactiveMethodsAreLeftOut(): void
    {
        model(ShippingMethodModel::class, false)->where('code', 'courier')->set('is_active', 0)->update();

        $this->assertSame([], (new ShippingService())->fixedRates('SK'));
    }

    #[DataProvider('provideMethodsWhosePriceDependsOnTheCartAreLeftOut')]
    public function testMethodsWhosePriceDependsOnTheCartAreLeftOut(string $column, int $value): void
    {
        model(ShippingMethodModel::class, false)->where('code', 'courier')->set($column, $value)->update();

        $this->assertSame([], (new ShippingService())->fixedRates('SK'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideMethodsWhosePriceDependsOnTheCartAreLeftOut(): iterable
    {
        yield 'minimum order' => ['min_order_gross', 1000];

        yield 'maximum order' => ['max_order_gross', 100000];

        yield 'weight limit' => ['max_weight_g', 30000];
    }

    public function testOnlyTheBuiltInFlatRateDriverCounts(): void
    {
        $config          = new ShippingConfig();
        $config->drivers = [FlatRate::CODE => FlatRate::class, Pickup::CODE => Pickup::class, FakeHomeDriver::CODE => FakeHomeDriver::class];
        Factories::injectMock('config', ShippingConfig::class, $config);

        $this->method('fake_home', ['driver' => FakeHomeDriver::CODE, 'price_gross' => 100]);
        $this->method('unknown', ['driver' => 'not_registered', 'price_gross' => 100]);

        $this->assertSame([['SK', 490, 6000]], $this->plain((new ShippingService())->fixedRates('SK')));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function method(string $code, array $values): void
    {
        $this->db->table('shipping_methods')->insert([
            'code'        => $code,
            'driver'      => FlatRate::CODE,
            'price_gross' => 500,
            'countries'   => '["DE"]',
            'is_active'   => 1,
            'position'    => 5,
            ...$values,
        ]);
    }

    /**
     * @param list<FixedRate> $rates
     *
     * @return list<array{string, int, int|null}>
     */
    private function plain(array $rates): array
    {
        return array_map(static fn (FixedRate $rate): array => [$rate->countryCode, $rate->priceGross, $rate->freeFromGross], $rates);
    }

    /**
     * @param list<FixedRate> $rates
     *
     * @return list<FixedRate>
     */
    private function sorted(array $rates): array
    {
        usort($rates, static fn (FixedRate $a, FixedRate $b): int => [$a->priceGross, $a->countryCode] <=> [$b->priceGross, $b->countryCode]);

        return $rates;
    }
}
