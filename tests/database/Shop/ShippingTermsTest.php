<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder;
use IgniterShop\Shop\ViewModels\ShippingTerms;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class ShippingTermsTest extends DatabaseTestCase
{
    protected $seed = ShippingMethodSeeder::class;

    public function testNoDispatchTimeUnlessTheShopStatesOne(): void
    {
        $this->assertNull(ShippingTerms::current('SK')->dispatchDays);

        setting()->set('Orders.shipWithinWorkingDays', '0');
        $this->assertNull(ShippingTerms::current('SK')->dispatchDays);
    }

    public function testDispatchTimeAndRatesComeFromTheShop(): void
    {
        setting()->set('Orders.shipWithinWorkingDays', '2');

        $terms = ShippingTerms::current('SK');

        $this->assertSame(2, $terms->dispatchDays);
        $this->assertCount(1, $terms->rates);
        $this->assertSame(490, $terms->rates[0]->priceGross);
    }
}
