<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Libraries\ProductListingQuery;
use IgniterShop\Shop\Libraries\VisibleCategoryTree;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Shop\StorefrontFixtures;

/**
 * @internal
 */
final class ProductListingQueryTest extends DatabaseTestCase
{
    use StorefrontFixtures;

    protected $seed = TaxRatesSeeder::class;

    public function testOnlyActiveProductsWithALiveVariantInTheCategories(): void
    {
        $category = $this->category('Tričká');
        $other    = $this->category('Šály');
        $tee      = $this->product('TEE-1', 2490, [$category]);
        $this->product('TEE-2', 2490, [$category], 'draft');
        $this->product('SCARF-1', 1990, [$other]);

        $page = $this->query()->page([$category], null, null, ProductSort::Newest, Locales::default(), 10, 0);

        $this->assertSame(['ids' => [$tee], 'total' => 1], $page);
        $this->assertSame(['ids' => [], 'total' => 0], $this->query()->page([], null, null, ProductSort::Newest, Locales::default(), 10, 0));
    }

    public function testSortsByTheCheapestVariantAndPages(): void
    {
        $category = $this->category('Tričká');
        $cheap    = $this->product('TEE-C', 900, [$category]);
        $dear     = $this->product('TEE-D', 3000, [$category]);
        $varied   = $this->product('TEE-V', 5000, [$category]);
        (new ProductService())->addVariant($varied, ['sku' => 'TEE-V2', 'price_gross' => 1500]);

        $this->assertSame([$cheap, $varied, $dear], $this->query()->page([$category], null, null, ProductSort::PriceAsc, Locales::default(), 10, 0)['ids']);
        $this->assertSame([$dear, $varied, $cheap], $this->query()->page([$category], null, null, ProductSort::PriceDesc, Locales::default(), 10, 0)['ids']);

        $second = $this->query()->page([$category], null, null, ProductSort::PriceAsc, Locales::default(), 2, 2);
        $this->assertSame(['ids' => [$dear], 'total' => 3], $second);
    }

    public function testTheRecommendedOrderPutsThePlacedProductsFirst(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $category = $this->category('Tričká');
        $child    = $this->category('Detské', $category);
        $placed   = $this->product('TEE-P', 2490, [$category]);
        Time::setTestNow('2026-01-02 10:00:00');
        $newer = $this->product('TEE-N', 2490, [$child]);
        Time::setTestNow();

        $ids = [$category, $child];

        $this->assertSame([$newer, $placed], $this->query()->page($ids, null, null, ProductSort::Recommended, Locales::default(), 10, 0)['ids']);
        $this->assertSame([$placed, $newer], $this->query()->page($ids, null, null, ProductSort::Recommended, Locales::default(), 10, 0, $category)['ids']);
    }

    public function testTheRecommendedOrderFollowsThePositionAndZeroKeepsTheNewestFirst(): void
    {
        $category = $this->category('Tričká');
        Time::setTestNow('2026-01-01 10:00:00');
        $oldest = $this->product('TEE-1', 2490, [$category]);
        Time::setTestNow('2026-01-02 10:00:00');
        $middle = $this->product('TEE-2', 2490, [$category]);
        Time::setTestNow('2026-01-03 10:00:00');
        $newest = $this->product('TEE-3', 2490, [$category]);
        Time::setTestNow();
        $ids = fn (ProductSort $sort): array => $this->query()->page([$category], null, null, $sort, Locales::default(), 10, 0)['ids'];

        // Every position 0: the newest first, as before positions were used
        $this->assertSame([$newest, $middle, $oldest], $ids(ProductSort::Recommended));

        $this->db->table('products')->where('id', $oldest)->update(['position' => 1]);
        $this->db->table('products')->where('id', $middle)->update(['position' => 2]);

        // Position 0 first (the newest first among them), then 1, then 2; "Newest" ignores it
        $this->assertSame([$newest, $oldest, $middle], $ids(ProductSort::Recommended));
        $this->assertSame([$newest, $middle, $oldest], $ids(ProductSort::Newest));

        $this->db->table('products')->where('id', $newest)->update(['position' => 5]);

        $this->assertSame([$oldest, $middle, $newest], $ids(ProductSort::Recommended));
    }

    public function testFiltersByOptionValuePriceAndStock(): void
    {
        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $small   = $options->createValue($size, ['code' => 's'], [Locales::default() => ['name' => 'S']]);
        $large   = $options->createValue($size, ['code' => 'l'], [Locales::default() => ['name' => 'L']]);

        $category = $this->category('Tričká');
        $smallTee = $this->product('TEE-S', 1000, [$category]);
        $largeTee = $this->product('TEE-L', 3000, [$category], 'active', ['stock_on_hand' => 0]);
        $products = new ProductService();
        $products->setOptionValues((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-S']), [$size => $small]);
        $products->setOptionValues((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-L']), [$size => $large]);

        $filtered = fn (ProductFilters $filters): array => $this->query()->page([$category], $filters, null, ProductSort::PriceAsc, Locales::default(), 10, 0)['ids'];

        $this->assertSame([$smallTee], $filtered(new ProductFilters([], [$small])));
        $this->assertSame([$smallTee, $largeTee], $filtered(new ProductFilters([], [$small, $large])));
        $this->assertSame([$largeTee], $filtered(new ProductFilters([], [], 2000)));
        $this->assertSame([$smallTee], $filtered(new ProductFilters([], [], null, 2000)));
        $this->assertSame([$smallTee], $filtered(new ProductFilters([], [], null, null, true)));
        // An unknown value matches nothing rather than everything
        $this->assertSame([], $filtered(new ProductFilters([], [999999])));
    }

    public function testACategoryFilterIncludesItsSubcategories(): void
    {
        $top   = $this->category('Doplnky');
        $child = $this->category('Čiapky', $top);
        $other = $this->category('Tričká');
        $hat   = $this->product('HAT-1', 1000, [$child]);
        $this->product('TEE-1', 1000, [$other]);

        $this->assertSame([$hat], $this->query()->page(null, new ProductFilters([$top]), null, ProductSort::Newest, Locales::default(), 10, 0)['ids']);
    }

    public function testTheTextMatchesNamesAndSkus(): void
    {
        $mug = $this->product('MUG-1', 1000);
        $pen = $this->product('PEN-7', 1000);

        $this->assertSame([$mug], $this->query()->page(null, new ProductFilters(), 'Produkt MUG', ProductSort::Newest, Locales::second(), 10, 0)['ids']);
        $this->assertSame([$pen], $this->query()->page(null, new ProductFilters(), 'PEN-7', ProductSort::Newest, Locales::default(), 10, 0)['ids']);
    }

    public function testFacetsAreTheValuesAndThePriceRange(): void
    {
        $options  = new OptionService();
        $size     = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $small    = $options->createValue($size, ['code' => 's'], [Locales::default() => ['name' => 'S']]);
        $category = $this->category('Tričká');
        $this->product('TEE-S', 1000, [$category]);
        $this->product('TEE-X', 4000, [$category]);
        (new ProductService())->setOptionValues((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-S']), [$size => $small]);

        $this->assertSame(['valueIds' => [$small], 'priceMin' => 1000, 'priceMax' => 4000], $this->query()->facets([$category]));
        $this->assertSame(['valueIds' => [], 'priceMin' => null, 'priceMax' => null], $this->query()->facets([]));
    }

    public function testNewestFirst(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $older = $this->product('OLD-1', 1000);
        Time::setTestNow('2026-01-02 10:00:00');
        $newer = $this->product('NEW-1', 1000);
        Time::setTestNow();

        $this->assertSame([$newer, $older], $this->query()->newest(null, 10));
        $this->assertSame([$newer], $this->query()->newest(null, 1));
    }

    private function query(): ProductListingQuery
    {
        return new ProductListingQuery(new VisibleCategoryTree(), Locales::default());
    }
}
