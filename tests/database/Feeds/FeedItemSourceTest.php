<?php

declare(strict_types=1);

namespace Tests\Database\Feeds;

use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Data\FeedItem;
use IgniterShop\Feeds\Libraries\FeedItemSource;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class FeedItemSourceTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private CategoryService $categories;
    private Feeds $config;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->categories = new CategoryService();
        $this->config     = new Feeds();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    public function testOnlyActiveProductsInVisibleCategories(): void
    {
        $bags   = $this->category('Tašky', 'Bags');
        $hidden = $this->category('Skryté', 'Hidden', false);
        $below  = $this->category('Pod skrytou', 'Below hidden', true, $hidden);

        $this->product('Taška', 'TOTE-1', 1590, 'active', [$bags]);
        $this->product('Návrh', 'DRAFT-1', 990, 'draft', [$bags]);
        $this->product('Archív', 'ARCH-1', 990, 'archived', [$bags]);
        $this->product('V skrytej', 'HIDDEN-1', 990, 'active', [$hidden]);
        $this->product('Pod skrytou', 'BELOW-1', 990, 'active', [$below]);
        $this->product('Bez kategórie', 'NOCAT-1', 990, 'active', []);
        $deleted = $this->product('Zmazaný', 'DEL-1', 990, 'active', [$bags]);
        $this->db->table('products')->where('id', $deleted)->update(['deleted_at' => '2026-11-01 10:00:00']);

        $source = new FeedItemSource($this->config);
        $items  = $this->collect($source);

        $this->assertSame(['TOTE-1'], array_map(static fn (FeedItem $item): string => $item->sku, $items));
        $this->assertSame(['count' => 3, 'examples' => ['HIDDEN-1', 'BELOW-1', 'NOCAT-1']], $source->skipped()[FeedItemSource::NO_CATEGORY]);
    }

    public function testAnItemCarriesWhatTheFeedsNeed(): void
    {
        $accessories = $this->category('Doplnky', 'Accessories');
        $bags        = $this->category('Tašky', 'Bags', true, $accessories);
        $productId   = $this->product('Taška & spol.', 'TOTE-1', 1590, 'active', [$bags], [
            'description' => 'Pevná taška.',
            'specs'       => "Materiál: bavlna\nPoznámka bez názvu",
        ], false);
        $this->db->table('product_variants')->where('product_id', $productId)->update(['gtin' => '5996425916680', 'weight_g' => 450, 'compare_at_price_gross' => 1990]);
        $this->image($productId, 'ab/abcdef', 1600);
        $this->image($productId, 'cd/cdefgh', 500, 1);

        $items = $this->collect(new FeedItemSource($this->config));

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame($productId, $item->productId);
        $this->assertNull($item->groupId);
        $this->assertSame('Taška & spol.', $item->title);
        $this->assertSame('Pevná taška.', $item->description);
        $this->assertSame(url_to('shop-product', 'taska-spol'), $item->url);
        $renditions = new ImageRenditions();
        $this->assertSame([$renditions->url('ab/abcdef', 1280, 'jpg'), $renditions->url('cd/cdefgh', 500, 'jpg')], $item->images);
        $this->assertStringStartsWith('http', $item->images[0]);
        $this->assertSame(1590, $item->priceGross);
        $this->assertSame(1990, $item->compareAtGross);
        $this->assertSame(StockState::InStock, $item->stock);
        $this->assertSame(0, $item->deliveryDays);
        $this->assertSame('5996425916680', $item->gtin);
        $this->assertSame(450, $item->weightGrams);
        $this->assertSame(config(Shop::class)->name, $item->brand);
        $this->assertSame(['Doplnky', 'Tašky'], $item->categoryPath);
        $this->assertSame([['name' => 'Materiál', 'value' => 'bavlna']], $item->specs);
        $this->assertSame('EUR', $item->currency);
    }

    public function testVariantsAreGroupedWithTheirColourAndOwnImages(): void
    {
        $bags      = $this->category('Tašky', 'Bags');
        $colour    = (new OptionService())->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba'], Locales::second() => ['name' => 'Colour']]);
        $green     = (new OptionService())->createValue($colour, ['code' => 'green'], [Locales::default() => ['name' => 'zelená'], Locales::second() => ['name' => 'green']]);
        $red       = (new OptionService())->createValue($colour, ['code' => 'red'], [Locales::default() => ['name' => 'červená'], Locales::second() => ['name' => 'red']]);
        $productId = $this->product('Taška', 'TOTE-GREEN', 1590, 'active', [$bags], [], false);
        $greenId   = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TOTE-GREEN']);
        $redId     = $this->products->addVariant($productId, ['sku' => 'TOTE-RED', 'price_gross' => 1690, 'track_stock' => 1, 'stock_on_hand' => 0, 'allow_backorder' => 1, 'position' => 1]);
        $soldOut   = $this->products->addVariant($productId, ['sku' => 'TOTE-BLUE', 'price_gross' => 1690, 'track_stock' => 1, 'stock_on_hand' => 0, 'position' => 2]);
        $this->products->setOptionValues($greenId, [$colour => $green]);
        $this->products->setOptionValues($redId, [$colour => $red]);
        $this->image($productId, 'gg/general', 800);
        $this->image($productId, 'rr/redonly', 800, 1, $redId);
        $this->image($productId, 'bb/blueonly', 800, 2, $soldOut);

        $this->config->backorderDays = 10;
        $items                       = $this->collect(new FeedItemSource($this->config));

        // The sold-out variant is left out, not reported
        $this->assertSame(['TOTE-GREEN', 'TOTE-RED'], array_map(static fn (FeedItem $item): string => $item->sku, $items));
        $this->assertSame([(string) $productId, (string) $productId], array_map(static fn (FeedItem $item): ?string => $item->groupId, $items));
        $this->assertSame('Taška – zelená', $items[0]->title);
        $this->assertSame('zelená', $items[0]->colour);
        $this->assertSame([['name' => 'Farba', 'value' => 'zelená']], $items[0]->options);
        $this->assertSame('červená', $items[1]->colour);
        $this->assertSame(StockState::Backorder, $items[1]->stock);
        $this->assertSame(10, $items[1]->deliveryDays);

        $renditions = new ImageRenditions();
        $this->assertSame([$renditions->url('gg/general', 800, 'jpg')], $items[0]->images);
        $this->assertSame([$renditions->url('rr/redonly', 800, 'jpg'), $renditions->url('gg/general', 800, 'jpg')], $items[1]->images);
    }

    public function testAMadeToOrderVariantShipsWithinItsLeadTime(): void
    {
        $bags      = $this->category('Tašky', 'Bags');
        $productId = $this->product('Taška', 'TOTE-1', 1590, 'active', [$bags]);
        $this->products->addVariant($productId, ['sku' => 'TOTE-2', 'price_gross' => 1590, 'track_stock' => 1, 'stock_on_hand' => 0, 'availability' => 'made_to_order', 'lead_time_days' => 12, 'position' => 1]);
        $this->products->addVariant($productId, ['sku' => 'TOTE-3', 'price_gross' => 1590, 'track_stock' => 1, 'stock_on_hand' => 0, 'availability' => 'made_to_order', 'position' => 2]);

        $this->config->backorderDays = 9;
        $items                       = $this->collect(new FeedItemSource($this->config));

        $this->assertSame(['TOTE-1', 'TOTE-2', 'TOTE-3'], array_map(static fn (FeedItem $item): string => $item->sku, $items));
        $this->assertSame(StockState::MadeToOrder, $items[1]->stock);
        $this->assertSame(12, $items[1]->deliveryDays);
        // Without its own lead time: the configured backorder days
        $this->assertSame(9, $items[2]->deliveryDays);
        $this->assertSame(0, $items[0]->deliveryDays);
    }

    public function testVariantsWithoutAnImageOrAPriceAreReported(): void
    {
        $bags = $this->category('Tašky', 'Bags');
        $this->product('Bez obrázka', 'NOIMG-1', 1590, 'active', [$bags], [], false);
        $free = $this->product('Zadarmo', 'FREE-1', 0, 'active', [$bags]);

        $source = new FeedItemSource($this->config);

        $this->assertSame([], $this->collect($source));
        $this->assertSame(['count' => 1, 'examples' => ['NOIMG-1']], $source->skipped()[FeedItemSource::NO_IMAGE]);
        $this->assertSame(['count' => 1, 'examples' => ['FREE-1']], $source->skipped()[FeedItemSource::NO_PRICE]);
        $this->assertGreaterThan(0, $free);
    }

    public function testProductsAreReadInBatches(): void
    {
        $bags = $this->category('Tašky', 'Bags');

        foreach (range(1, 5) as $number) {
            $this->product('Taška ' . $number, 'TOTE-' . $number, 1000 + $number, 'active', [$bags]);
        }

        $this->config->batchSize = 2;
        $this->config->brand     = 'Demo Brand';

        $items = $this->collect(new FeedItemSource($this->config));

        $this->assertSame(['TOTE-1', 'TOTE-2', 'TOTE-3', 'TOTE-4', 'TOTE-5'], array_map(static fn (FeedItem $item): string => $item->sku, $items));
        $this->assertSame('Demo Brand', $items[4]->brand);
    }

    /**
     * @return list<FeedItem>
     */
    private function collect(FeedItemSource $source): array
    {
        return iterator_to_array($source->items(), false);
    }

    /**
     * @param list<int>            $categoryIds
     * @param array<string, mixed> $skExtra
     */
    private function product(string $name, string $sku, int $price, string $status, array $categoryIds, array $skExtra = [], bool $withImage = true): int
    {
        $productId = $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => $status],
            [Locales::default() => ['name' => $name] + $skExtra],
            ['sku' => $sku, 'price_gross' => $price, 'track_stock' => 1, 'stock_on_hand' => 5],
        );

        if ($categoryIds !== []) {
            $this->products->setCategories($productId, $categoryIds);
        }

        if ($withImage) {
            $this->image($productId, 'zz/' . strtolower($sku), 1600, 9);
        }

        return $productId;
    }

    private function image(int $productId, string $path, int $width, int $position = 0, ?int $variantId = null): void
    {
        // Rows only: the feed needs the URLs, not the files
        $this->db->table('product_images')->insert([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'path'       => $path,
            'alt'        => null,
            'width'      => $width,
            'height'     => $width,
            'has_webp'   => 0,
            'position'   => $position,
        ]);
    }

    private function category(string $skName, string $enName, bool $active = true, ?int $parentId = null): int
    {
        return $this->categories->create(
            ['parent_id' => $parentId, 'is_active' => $active],
            [Locales::default() => ['name' => $skName], Locales::second() => ['name' => $enName]],
        );
    }
}
