<?php

declare(strict_types=1);

namespace Tests\Unit\Shop;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\Libraries\CategoryPageBuilder;
use IgniterShop\Shop\ViewModels\PriceTag;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\VariantView;

/**
 * What the product and category pages derive without the database.
 *
 * @internal
 */
final class StorefrontPagesTest extends CIUnitTestCase
{
    public function testNoQuantityPricesNoTierData(): void
    {
        $this->assertNull($this->product([$this->variant(1, new PriceTag(1000))])->tierData());
    }

    public function testTierDataPerVariantInTheAmountShown(): void
    {
        $product = $this->product([
            $this->variant(1, new PriceTag(1230), [['min' => 10, 'price' => new PriceTag(1107)]]),
            $this->variant(2, new PriceTag(2460)),
        ]);

        $this->assertSame([
            'net'      => false,
            'variants' => [
                1 => ['base' => 1230, 'tiers' => [['min' => 10, 'price' => 1107]]],
                2 => ['base' => 2460, 'tiers' => []],
            ],
        ], $product->tierData());
    }

    public function testNetTierDataInASectionForBusinesses(): void
    {
        $tier    = (new PriceTag(1107))->withNet('23.00');
        $product = $this->product([$this->variant(1, (new PriceTag(1230))->withNet('23.00'), [['min' => 10, 'price' => $tier]])]);

        $data = $product->tierData();

        $this->assertNotNull($data);
        $this->assertTrue($data['net']);
        $this->assertSame(1000, $data['variants'][1]['base']);
        $this->assertSame((int) $tier->priceNet, $data['variants'][1]['tiers'][0]['price']);
    }

    public function testCategoryUrlsLeaveTheDefaultsOut(): void
    {
        $base = url_to('shop-category', 'tricka');

        $this->assertSame($base, CategoryPageBuilder::url('tricka', ProductSort::default(), 1));
        $this->assertSame($base . '?sort=' . ProductSort::PriceAsc->value . '&page=2', CategoryPageBuilder::url('tricka', ProductSort::PriceAsc, 2));
        $this->assertSame($base . '?in_stock=1', CategoryPageBuilder::url('tricka', ProductSort::default(), 1, new ProductFilters([], [], null, null, true)));
    }

    /**
     * @param list<VariantView> $variants
     */
    private function product(array $variants): ProductView
    {
        return new ProductView(1, 'Tričko', 'tricko', '', '', 'Tričko', '', $variants);
    }

    /**
     * @param list<array{min: int, price: PriceTag}> $tiers
     */
    private function variant(int $id, PriceTag $price, array $tiers = []): VariantView
    {
        return new VariantView($id, 'SKU-' . $id, 'SKU-' . $id, $price, StockState::InStock, $tiers);
    }
}
