<?php

declare(strict_types=1);

namespace Tests\Database\Shipping;

use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\ShippingQuote;
use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Services\ShippingService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use stdClass;

/**
 * @internal
 */
final class ShippingServiceTest extends DatabaseTestCase
{
    protected $seed = ShippingMethodSeeder::class;

    public function testSeederCreatesCourierAndPickup(): void
    {
        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'driver' => FlatRate::CODE, 'price_gross' => 490, 'free_from_gross' => 6000]);
        $this->seeInDatabase('shipping_methods', ['code' => 'pickup', 'price_gross' => 0]);
        $this->seeInDatabase('shipping_method_translations', ['locale' => Locales::default(), 'name' => lang('Shipping.seed.courier.name')]);
        $this->seeInDatabase('shipping_method_translations', ['locale' => Locales::default(), 'name' => lang('Shipping.seed.pickup.name')]);
        $this->seeInDatabase('shipping_method_translations', ['locale' => Locales::second(), 'name' => lang('Shipping.seed.courier.name', [], Locales::second())]);
    }

    public function testSeederIsIdempotent(): void
    {
        $this->seed(ShippingMethodSeeder::class);

        $this->seeNumRecords(2, 'shipping_methods', []);
        $this->seeNumRecords(4, 'shipping_method_translations', []);
    }

    public function testListsMethodsWithPricesInOrder(): void
    {
        $quotes = (new ShippingService())->availableFor(new CartSummary(3000, 800, 2, 'SK'));

        $this->assertSame(['courier', 'pickup'], $this->codes($quotes));
        $this->assertSame(lang('Shipping.seed.courier.name'), $quotes[0]->name);
        $this->assertSame(490, $quotes[0]->priceGross);
        $this->assertTrue($quotes[0]->requiresAddress);
        $this->assertSame(lang('Shipping.seed.pickup.name'), $quotes[1]->name);
        $this->assertTrue($quotes[1]->isFree());
        $this->assertFalse($quotes[1]->requiresAddress);
    }

    public function testCourierIsFreeFromThreshold(): void
    {
        $quote = (new ShippingService())->quote('courier', new CartSummary(6000, 800, 2, 'SK'));

        $this->assertInstanceOf(ShippingQuote::class, $quote);
        $this->assertSame(0, $quote->priceGross);
    }

    public function testCourierIsNotOfferedAbroad(): void
    {
        $service = new ShippingService();
        $cart    = new CartSummary(3000, 800, 2, 'CZ');

        $this->assertSame(['pickup'], $this->codes($service->availableFor($cart)));
        $this->assertNull($service->quote('courier', $cart));
    }

    public function testSkipsInactiveAndUnknownMethods(): void
    {
        model(ShippingMethodModel::class, false)->where('code', 'courier')->set('is_active', 0)->update();

        $service = new ShippingService();
        $cart    = new CartSummary(3000, 800, 2, 'SK');

        $this->assertSame(['pickup'], $this->codes($service->availableFor($cart)));
        $this->assertNull($service->quote('courier', $cart));
        $this->assertNull($service->quote('nope', $cart));
    }

    public function testSkipsMethodWhoseDriverIsNotAShippingDriver(): void
    {
        $this->db->table('shipping_methods')->insert([
            'code'        => 'rogue',
            'driver'      => stdClass::class,
            'price_gross' => 100,
            'is_active'   => 1,
            'position'    => 0,
        ]);

        $quotes = (new ShippingService())->availableFor(new CartSummary(3000, 800, 2, 'SK'));

        $this->assertSame(['courier', 'pickup'], $this->codes($quotes));
    }

    public function testSeederPutsTheCourierCountryIntoTheColumn(): void
    {
        $this->seeInDatabase('shipping_methods', ['code' => 'courier', 'config' => null, 'max_weight_g' => null]);
        $this->assertSame(['SK'], json_decode((string) $this->grabFromDatabase('shipping_methods', 'countries', ['code' => 'courier']), true));
    }

    public function testConstraintsFromTheColumnsApplyToEveryDriver(): void
    {
        $model = model(ShippingMethodModel::class, false);
        $model->where('code', 'courier')->set(['max_weight_g' => 5000, 'min_order_gross' => 1000])->update();
        $model->where('code', 'pickup')->set(['max_order_gross' => 20000])->update();

        $service = new ShippingService();

        $this->assertSame(['courier', 'pickup'], $this->codes($service->availableFor(new CartSummary(3000, 5000, 1, 'SK'))));
        $this->assertSame(['pickup'], $this->codes($service->availableFor(new CartSummary(3000, 5001, 1, 'SK'))));
        $this->assertSame(['pickup'], $this->codes($service->availableFor(new CartSummary(999, 100, 1, 'SK'))));
        $this->assertSame(['courier'], $this->codes($service->availableFor(new CartSummary(20001, 100, 1, 'SK'))));
        $this->assertNull($service->quote('pickup', new CartSummary(20001, 100, 1, 'SK')));
    }

    public function testCountriesDoNotLimitAPickup(): void
    {
        // Pickup needs no address (Pickup::requiresAddress()), so it has no
        // destination country to check.
        model(ShippingMethodModel::class, false)->where('code', 'pickup')->set('countries', '["SK"]')->update();

        $service = new ShippingService();

        $this->assertSame(['pickup'], $this->codes($service->availableFor(new CartSummary(3000, 800, 2, 'AT'))));
        $this->assertInstanceOf(ShippingQuote::class, $service->quote('pickup', new CartSummary(3000, 800, 2, 'AT')));
    }

    public function testQuotesCarryTheFreeShippingThreshold(): void
    {
        $quotes = (new ShippingService())->availableFor(new CartSummary(3000, 800, 2, 'SK'));

        $this->assertSame(6000, $quotes[0]->freeFromGross);
        $this->assertNull($quotes[1]->freeFromGross);
    }

    public function testMethodNamesListEveryMethodInOrder(): void
    {
        model(ShippingMethodModel::class, false)->where('code', 'pickup')->set('is_active', 0)->update();

        $this->assertSame(['courier' => lang('Shipping.seed.courier.name'), 'pickup' => lang('Shipping.seed.pickup.name')], (new ShippingService())->methodNames());
    }

    public function testModelRejectsDuplicateCode(): void
    {
        $model = model(ShippingMethodModel::class, false);

        $this->assertFalse($model->insert(['code' => 'pickup', 'driver' => FlatRate::CODE, 'price_gross' => 0]));
        $this->assertArrayHasKey('code', $model->errors());
    }

    public function testModelRejectsNegativePrice(): void
    {
        $model = model(ShippingMethodModel::class, false);

        $this->assertFalse($model->insert(['code' => 'cheap', 'driver' => FlatRate::CODE, 'price_gross' => -1]));
        $this->assertArrayHasKey('price_gross', $model->errors());
    }

    /**
     * @param list<ShippingQuote> $quotes
     *
     * @return list<string>
     */
    private function codes(array $quotes): array
    {
        return array_map(static fn (ShippingQuote $quote): string => $quote->code, $quotes);
    }
}
