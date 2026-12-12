<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Shop\ViewModels\ProductJsonLd;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\VariantView;

/**
 * @internal
 */
final class ProductJsonLdTest extends CIUnitTestCase
{
    public function testEncodingIsSafeInsideAScriptElement(): void
    {
        $name = '</script><script>alert("x")</script> & <!-- \'quote\'';
        $json = ProductJsonLd::encode($this->product($name, 'Popis'), 'https://example.com/p/x', 'Demo Shop');

        foreach (['<', '>', '&', "'", '"x"'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $json);
        }

        $this->assertSame($name, json_decode($json, true, 512, JSON_THROW_ON_ERROR)['name']);
    }

    public function testUnicodeAndSlashesStayReadable(): void
    {
        $json = ProductJsonLd::encode($this->product('Tričko', ''), 'https://example.com/p/tricko', 'Demo Shop');

        $this->assertStringContainsString('"name":"Tričko"', $json);
        $this->assertStringContainsString('"url":"https://example.com/p/tricko"', $json);
        $this->assertStringNotContainsString('"description"', $json);
    }

    public function testShortDescriptionIsTheFallback(): void
    {
        $product = new ProductView(1, 'Hrnček', 'hrncek', 'Krátky popis', '', 'Hrnček', '', []);

        $this->assertSame('Krátky popis', ProductJsonLd::data($product, 'u', 'b')['description']);
        $this->assertArrayNotHasKey('offers', ProductJsonLd::data($product, 'u', 'b'));
    }

    public function testDecimalNeverUsesAFloat(): void
    {
        $this->assertSame('24.90', ProductJsonLd::decimal(2490));
        $this->assertSame('0.05', ProductJsonLd::decimal(5));
        $this->assertSame('1000.00', ProductJsonLd::decimal(100000));
        $this->assertSame('-1.50', ProductJsonLd::decimal(-150));
    }

    public function testAvailability(): void
    {
        $this->assertSame('https://schema.org/InStock', ProductJsonLd::availability(StockState::InStock));
        $this->assertSame('https://schema.org/BackOrder', ProductJsonLd::availability(StockState::Backorder));
        $this->assertSame('https://schema.org/OutOfStock', ProductJsonLd::availability(StockState::OutOfStock));
        $this->assertSame('https://schema.org/MadeToOrder', ProductJsonLd::availability(StockState::MadeToOrder));
    }

    public function testMadeToMeasureProductsAreNotReturnable(): void
    {
        $variants = [new VariantView(10, 'SKU-1', 'SKU-1', new PriceTag(2490), StockState::InStock)];
        $made     = new ProductView(1, 'Mug', 'mug', '', '', 'Mug', '', $variants, isMadeToMeasure: true);

        $offer = ProductJsonLd::data($made, 'u', 'b', [], 'SK')['offers'][0];

        $this->assertSame(
            ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => 'SK', 'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'],
            $offer['hasMerchantReturnPolicy'],
        );

        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', ProductJsonLd::data($this->product('Mug', ''), 'u', 'b', [], 'SK')['offers'][0]);
        // No seller country: no policy, as Google requires one
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', ProductJsonLd::data($made, 'u', 'b')['offers'][0]);
    }

    private function product(string $name, string $description): ProductView
    {
        return new ProductView(1, $name, 'x', '', $description, $name, '', [
            new VariantView(10, 'SKU-1', 'SKU-1', new PriceTag(2490), StockState::InStock),
        ]);
    }
}
