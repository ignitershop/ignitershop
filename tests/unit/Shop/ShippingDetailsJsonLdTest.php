<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shipping\Data\FixedRate;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Shop\ViewModels\ProductJsonLd;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\ShippingDetailsJsonLd;
use IgniterShop\Shop\ViewModels\ShippingTerms;
use IgniterShop\Shop\ViewModels\VariantView;

/**
 * @internal
 */
final class ShippingDetailsJsonLdTest extends CIUnitTestCase
{
    public function testOneRateForOneCountry(): void
    {
        $details = ShippingDetailsJsonLd::for(new ShippingTerms([new FixedRate('SK', 490)]), $this->variant(), 2490, 'EUR');

        $this->assertSame([[
            '@type'               => 'OfferShippingDetails',
            'shippingRate'        => ['@type' => 'MonetaryAmount', 'value' => '4.90', 'currency' => 'EUR'],
            'shippingDestination' => [['@type' => 'DefinedRegion', 'addressCountry' => 'SK']],
        ]], $details);
    }

    public function testNothingIsStatedWithoutRates(): void
    {
        $this->assertSame([], ShippingDetailsJsonLd::for(new ShippingTerms([], 2), $this->variant(), 2490, 'EUR'));
    }

    public function testTheCheapestMethodWinsPerCountry(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490), new FixedRate('SK', 390), new FixedRate('CZ', 690)]);

        $details = ShippingDetailsJsonLd::for($terms, $this->variant(), 2490, 'EUR');

        $this->assertSame(['6.90', '3.90'], array_map(static fn (array $block): string => $block['shippingRate']['value'], $details));
        $this->assertSame([['@type' => 'DefinedRegion', 'addressCountry' => 'CZ']], $details[0]['shippingDestination']);
        $this->assertSame([['@type' => 'DefinedRegion', 'addressCountry' => 'SK']], $details[1]['shippingDestination']);
    }

    public function testCountriesWithTheSamePriceShareOneBlock(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490), new FixedRate('CZ', 490), new FixedRate('AT', 490)]);

        $details = ShippingDetailsJsonLd::for($terms, $this->variant(), 2490, 'EUR');

        $this->assertCount(1, $details);
        $this->assertSame(['AT', 'CZ', 'SK'], array_column($details[0]['shippingDestination'], 'addressCountry'));
    }

    public function testShippingIsFreeWhenOnePieceReachesTheThreshold(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490, 6000)]);

        $this->assertSame('4.90', ShippingDetailsJsonLd::for($terms, $this->variant(), 5999, 'EUR')[0]['shippingRate']['value']);
        $this->assertSame('0.00', ShippingDetailsJsonLd::for($terms, $this->variant(), 6000, 'EUR')[0]['shippingRate']['value']);
    }

    public function testAFreeMethodBeatsAPaidOneOnlyForThePriceItApplies(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490), new FixedRate('SK', 800, 1000)]);

        $this->assertSame('4.90', ShippingDetailsJsonLd::for($terms, $this->variant(), 999, 'EUR')[0]['shippingRate']['value']);
        $this->assertSame('0.00', ShippingDetailsJsonLd::for($terms, $this->variant(), 1000, 'EUR')[0]['shippingRate']['value']);
    }

    public function testHandlingTimeOfGoodsInStockIsTheShopWideDispatchTime(): void
    {
        $details = ShippingDetailsJsonLd::for(new ShippingTerms([new FixedRate('SK', 490)], 2), $this->variant(), 2490, 'EUR');

        $this->assertSame([
            '@type'        => 'ShippingDeliveryTime',
            'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY'],
        ], $details[0]['deliveryTime']);
        $this->assertArrayNotHasKey('transitTime', $details[0]['deliveryTime']);
    }

    public function testNoDeliveryTimeWithoutADispatchTime(): void
    {
        $details = ShippingDetailsJsonLd::for(new ShippingTerms([new FixedRate('SK', 490)]), $this->variant(), 2490, 'EUR');

        $this->assertArrayNotHasKey('deliveryTime', $details[0]);
    }

    public function testMadeToOrderUsesItsOwnLeadTime(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490)], 2);

        $withLead = ShippingDetailsJsonLd::for($terms, $this->variant(StockState::MadeToOrder, 10), 2490, 'EUR');
        $without  = ShippingDetailsJsonLd::for($terms, $this->variant(StockState::MadeToOrder), 2490, 'EUR');
        $none     = ShippingDetailsJsonLd::for(new ShippingTerms([new FixedRate('SK', 490)]), $this->variant(StockState::MadeToOrder), 2490, 'EUR');

        $this->assertSame(10, $withLead[0]['deliveryTime']['handlingTime']['maxValue']);
        $this->assertSame(1, $withLead[0]['deliveryTime']['handlingTime']['minValue']);
        // As the order page counts: without a lead time, the shop-wide days
        $this->assertSame(2, $without[0]['deliveryTime']['handlingTime']['maxValue']);
        $this->assertArrayNotHasKey('deliveryTime', $none[0]);
    }

    public function testNoDeliveryTimeForGoodsThatDoNotShipFromStock(): void
    {
        $terms = new ShippingTerms([new FixedRate('SK', 490)], 2);

        foreach ([StockState::Backorder, StockState::OutOfStock] as $stock) {
            $this->assertArrayNotHasKey('deliveryTime', ShippingDetailsJsonLd::for($terms, $this->variant($stock, 5), 2490, 'EUR')[0], $stock->name);
        }

        $personalized = new VariantView(10, 'SKU-1', 'SKU-1', new PriceTag(2490), StockState::InStock, personalized: true);

        $details = ShippingDetailsJsonLd::for($terms, $personalized, 2490, 'EUR');

        // A personalised variant still has a rate, only no delivery time
        $this->assertSame('4.90', $details[0]['shippingRate']['value']);
        $this->assertArrayNotHasKey('deliveryTime', $details[0]);
    }

    public function testOffersCarryShippingDetailsOnlyWhenTermsAreGiven(): void
    {
        $product = new ProductView(1, 'Mug', 'mug', '', '', 'Mug', '', [$this->variant()]);
        $terms   = new ShippingTerms([new FixedRate('SK', 490, 2000)], 3);

        $this->assertArrayNotHasKey('shippingDetails', ProductJsonLd::data($product, 'u', 'b')['offers'][0]);
        $this->assertArrayNotHasKey('shippingDetails', ProductJsonLd::data($product, 'u', 'b', [], 'SK', new ShippingTerms())['offers'][0]);

        $offer = ProductJsonLd::data($product, 'u', 'b', [], 'SK', $terms)['offers'][0];

        $this->assertSame('0.00', $offer['shippingDetails'][0]['shippingRate']['value']);
        $this->assertSame(3, $offer['shippingDetails'][0]['deliveryTime']['handlingTime']['maxValue']);
        $this->assertStringContainsString('"shippingDetails":[{"@type":"OfferShippingDetails"', ProductJsonLd::encode($product, 'u', 'b', [], 'SK', $terms));
    }

    public function testEachVariantGetsItsOwnRate(): void
    {
        $variants = [
            new VariantView(10, 'A', 'A', new PriceTag(1500), StockState::InStock),
            new VariantView(11, 'B', 'B', new PriceTag(2500), StockState::InStock),
        ];
        $product = new ProductView(1, 'Mug', 'mug', '', '', 'Mug', '', $variants);

        $offers = ProductJsonLd::data($product, 'u', 'b', [], '', new ShippingTerms([new FixedRate('SK', 490, 2000)]))['offers'];

        $this->assertSame('4.90', $offers[0]['shippingDetails'][0]['shippingRate']['value']);
        $this->assertSame('0.00', $offers[1]['shippingDetails'][0]['shippingRate']['value']);
    }

    private function variant(StockState $stock = StockState::InStock, ?int $leadTimeDays = null): VariantView
    {
        return new VariantView(10, 'SKU-1', 'SKU-1', new PriceTag(2490), $stock, leadTimeDays: $leadTimeDays);
    }
}
