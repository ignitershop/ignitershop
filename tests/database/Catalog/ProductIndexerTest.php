<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Search\Libraries\Highlight;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class ProductIndexerTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testOneDocumentPerLocaleWithEverythingTheStorefrontSearchNeeds(): void
    {
        Time::setTestNow('2026-11-19 10:00:00');

        $categories = new CategoryService();
        $parent     = $categories->create(['parent_id' => null], [Locales::default() => ['name' => 'Oblečenie'], Locales::second() => ['name' => 'Clothing']]);
        $child      = $categories->create(['parent_id' => $parent], [Locales::default() => ['name' => 'Tričká'], Locales::second() => ['name' => 'T-shirts']]);
        $hidden     = $categories->create(['parent_id' => null, 'is_active' => false], [Locales::default() => ['name' => 'Skryté'], Locales::second() => ['name' => 'Hidden']]);

        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť'], Locales::second() => ['name' => 'Size']]);
        $small   = $options->createValue($size, ['code' => 's', 'position' => 1], [Locales::default() => ['name' => 'S'], Locales::second() => ['name' => 'S']]);
        $large   = $options->createValue($size, ['code' => 'l', 'position' => 2], [Locales::default() => ['name' => 'L'], Locales::second() => ['name' => 'L']]);
        $colour  = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba'], Locales::second() => ['name' => 'Colour']]);
        $red     = $options->createValue($colour, ['code' => 'red'], [Locales::default() => ['name' => 'Červená'], Locales::second() => ['name' => 'Red']]);

        $productId = $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [
                Locales::default() => ['name' => 'Tričko ' . Highlight::PRE . 'Lúka', 'short_description' => '<b>Bavlnené</b>  tričko.', 'description' => "Dlhý\npopis."],
                Locales::second()  => ['name' => 'Lúka T-shirt', 'short_description' => 'Cotton T-shirt.'],
            ],
            ['sku' => 'TEE-S', 'price_gross' => 2490, 'track_stock' => 1, 'stock_on_hand' => 0],
        );
        $large1 = $this->products->addVariant($productId, ['sku' => 'TEE-L', 'price_gross' => 2990, 'track_stock' => 1, 'stock_on_hand' => 3]);
        $gone   = $this->products->addVariant($productId, ['sku' => 'TEE-RED', 'price_gross' => 100, 'track_stock' => 0]);
        $this->products->deleteVariant($gone);
        $this->products->setCategories($productId, [$child, $hidden]);
        $this->db->table('products')->where('id', $productId)->update(['is_made_to_measure' => 1]);

        $smallVariant = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-S']);
        $this->db->table('variant_option_values')->insertBatch([
            ['variant_id' => $smallVariant, 'option_value_id' => $small],
            ['variant_id' => $large1, 'option_value_id' => $large],
            ['variant_id' => $gone, 'option_value_id' => $red],
        ]);

        $documents = iterator_to_array((new ProductIndexer())->documents(), false);

        $this->assertCount(2, $documents);
        [$sk, $en] = $documents[0]['locale'] === Locales::default() ? $documents : array_reverse($documents);

        $this->assertSame([
            'id'                 => $productId . '-' . Locales::default(),
            'product_id'         => $productId,
            'locale'             => Locales::default(),
            'name'               => 'Tričko Lúka',
            'slug'               => 'tricko-luka',
            'short_description'  => 'Bavlnené tričko.',
            'description'        => 'Dlhý popis.',
            'skus'               => ['TEE-S', 'TEE-L'],
            'categories'         => ['Tričká'],
            'category_paths'     => ['Oblečenie > Tričká'],
            'category_ids'       => [$parent, $child],
            'option_values'      => ['S', 'L'],
            'option_value_ids'   => [$small, $large],
            'price_min'          => 2490,
            'price_max'          => 2990,
            'in_stock'           => true,
            'is_made_to_measure' => true,
            'created_at'         => Time::parse('2026-11-19 10:00:00')->getTimestamp(),
            'image_url'          => null,
        ], $sk);

        $this->assertSame($productId . '-' . Locales::second(), $en['id']);
        $this->assertSame('Lúka T-shirt', $en['name']);
        $this->assertSame('Cotton T-shirt.', $en['short_description']);
        $this->assertSame(['T-shirts'], $en['categories']);
        $this->assertSame(['Clothing > T-shirts'], $en['category_paths']);
    }

    public function testAMissingTranslationFallsBackToTheDefaultLocale(): void
    {
        $productId = $this->product('Hrnček', 'MUG-1');

        $documents = iterator_to_array((new ProductIndexer())->documentsFor([$productId]), false);

        $this->assertSame(['Hrnček', 'Hrnček'], array_column($documents, 'name'));
        $this->assertEqualsCanonicalizing([Locales::default(), Locales::second()], array_column($documents, 'locale'));
    }

    public function testOnlyActiveNotDeletedProductsWithALiveVariantAreIndexed(): void
    {
        $active   = $this->product('Aktívny', 'A-1');
        $draft    = $this->product('Rozpracovaný', 'D-1', 'draft');
        $archived = $this->product('Archivovaný', 'R-1', 'archived');
        $deleted  = $this->product('Zmazaný', 'X-1');
        $this->db->table('products')->where('id', $deleted)->update(['deleted_at' => Time::now()->toDateTimeString()]);
        $noVariant = $this->product('Bez variantu', 'V-1');
        $this->db->table('product_variants')->where('product_id', $noVariant)->update(['deleted_at' => Time::now()->toDateTimeString()]);
        $outOfStock = $this->product('Vypredaný', 'O-1', 'active', 0);

        $indexer = new ProductIndexer();
        $ids     = array_values(array_unique(array_column(iterator_to_array($indexer->documents(), false), 'product_id')));

        $this->assertEqualsCanonicalizing([$active, $outOfStock], $ids);
        $this->assertSame([], iterator_to_array($indexer->documentsFor([$draft, $archived, $deleted, $noVariant]), false));
        $this->assertEqualsCanonicalizing([$draft . '-' . Locales::default(), $draft . '-' . Locales::second()], $indexer->documentIdsFor([$draft]));

        $outOfStockDocs = iterator_to_array($indexer->documentsFor([$outOfStock]), false);
        $this->assertFalse($outOfStockDocs[0]['in_stock']);
    }

    public function testSinceOnlyYieldsRecentlyChangedProducts(): void
    {
        Time::setTestNow('2026-11-01 10:00:00');
        $this->product('Starý', 'OLD-1');
        Time::setTestNow('2026-11-19 10:00:00');
        $recent = $this->product('Nový', 'NEW-1');

        $documents = iterator_to_array((new ProductIndexer())->documents(Time::parse('2026-11-18 00:00:00')), false);

        $this->assertSame([$recent, $recent], array_column($documents, 'product_id'));
    }

    private function product(string $name, string $sku, string $status = 'active', int $stock = 5): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => $status],
            [Locales::default() => ['name' => $name]],
            ['sku' => $sku, 'price_gross' => 1000, 'track_stock' => 1, 'stock_on_hand' => $stock],
        );
    }
}
