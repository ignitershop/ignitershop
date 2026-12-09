<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Libraries\PriceAdjustment;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductCsvExport;
use IgniterShop\Catalog\Services\ProductCsvImport;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * Changes to many products at once: bulk price and status, and the CSV
 * export and import.
 *
 * @internal
 */
final class ProductBulkChangesTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        Time::setTestNow('2026-06-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testAdjustPricesRoundsAndRecordsHistory(): void
    {
        $tee   = $this->createProduct('Tričko', 'TEE', 2495);
        $teeM  = $this->products->addVariant($tee, ['sku' => 'TEE-M', 'price_gross' => 1]);
        $mug   = $this->createProduct('Hrnček', 'MUG', 999);
        $other = $this->createProduct('Šál', 'SCARF', 1500);

        Time::setTestNow('2026-06-02 08:00:00');
        $counts = $this->products->adjustPrices([$tee, $mug], PriceAdjustment::fromInput('decrease', 'percent', '10'));

        // 1 cent stays 1 cent: skipped
        $this->assertSame(['changed' => 2, 'skipped' => 1], $counts);
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 2246]);
        $this->seeInDatabase('product_variants', ['sku' => 'TEE-M', 'price_gross' => 1]);
        $this->seeInDatabase('product_variants', ['sku' => 'MUG', 'price_gross' => 899]);
        $this->seeInDatabase('product_variants', ['sku' => 'SCARF', 'price_gross' => 1500]);

        $teeId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE']);
        $this->seeInDatabase('price_history', ['variant_id' => $teeId, 'price_gross' => 2246, 'valid_from' => '2026-06-02 08:00:00']);
        $this->seeNumRecords(1, 'price_history', ['variant_id' => $teeM]);
        $this->assertGreaterThan(0, $other);
    }

    public function testAdjustPricesByAnAmountNeverGoesBelowACent(): void
    {
        $mug = $this->createProduct('Hrnček', 'MUG', 300);

        $this->products->adjustPrices([$mug], PriceAdjustment::fromInput('decrease', 'amount', '5'));

        $this->seeInDatabase('product_variants', ['sku' => 'MUG', 'price_gross' => 1]);
    }

    public function testSetStatusArchivesAndRestores(): void
    {
        $mug = $this->createProduct('Hrnček', 'MUG', 300);

        $this->assertTrue($this->products->setStatus($mug, ProductStatus::Archived));
        $this->seeInDatabase('products', ['id' => $mug, 'status' => 'archived']);
        $this->dontSeeInDatabase('products', ['id' => $mug, 'deleted_at' => null]);

        $this->assertFalse($this->products->setStatus($mug, ProductStatus::Archived));

        $this->assertTrue($this->products->setStatus($mug, ProductStatus::Active));
        $this->seeInDatabase('products', ['id' => $mug, 'status' => 'active', 'deleted_at' => null]);
        $this->assertFalse($this->products->setStatus($mug, ProductStatus::Active));
    }

    public function testExportHasOneRowPerVariant(): void
    {
        $tee = $this->createProduct('=Tričko', 'TEE', 2490);
        $this->products->addVariant($tee, ['sku' => 'TEE-M', 'price_gross' => 2690, 'track_stock' => 0, 'gtin' => '5996425916680']);
        $mug  = $this->createProduct('Hrnček', 'MUG', 999);
        $cats = new CategoryService();
        $this->products->setCategories($tee, [$cats->create([], [Locales::default() => ['name' => 'Tričká']]), $cats->create([], [Locales::default() => ['name' => 'Výpredaj']])]);

        $csv = (new ProductCsvExport())->csv([$mug, $tee]);

        $this->assertStringStartsWith(ProductCsvExport::BOM . "sku;name;status;price;stock;gtin;categories\n", $csv);
        $this->assertSame([
            ['MUG', 'Hrnček', 'draft', '9,99', '3', '', ''],
            ['TEE', "'=Tričko", 'draft', '24,90', '3', '', 'Tričká | Výpredaj'],
            ['TEE-M', "'=Tričko", 'draft', '26,90', '', '5996425916680', 'Tričká | Výpredaj'],
        ], (new ProductCsvExport())->rows([$mug, $tee]));
    }

    public function testImportAppliesValidRowsAndSkipsTheRest(): void
    {
        $tee = $this->createProduct('Tričko', 'TEE', 2490);
        $mug = $this->createProduct('Hrnček', 'MUG', 999);
        $this->products->setStatus($mug, ProductStatus::Archived);

        $import = new ProductCsvImport(new ProductCsv());
        $csv    = (new ProductCsvExport())->csv([$tee, $mug]);
        $csv    = str_replace(['TEE;Tričko;draft;24,90;3', 'MUG;Hrnček;archived;9,99;3'], ['TEE;Tričko;active;19,90;12', 'MUG;Hrnček;active;abc;5'], $csv) . "NOPE;;;1;;;\n";

        $preview = $import->preview($csv);
        $this->assertSame([2490, 1990], $preview[0]['price']);
        $this->assertSame([3, 12], $preview[0]['stock']);
        $this->assertSame(['draft', 'active'], $preview[0]['status']);
        $this->assertNotSame([], $preview[1]['errors']);
        $this->assertNotSame([], $preview[2]['errors']);

        Time::setTestNow('2026-06-03 09:00:00');
        $counts = $import->apply($csv);

        $this->assertSame(['variants' => 1, 'products' => 1, 'skipped' => 2], $counts);
        $this->seeInDatabase('product_variants', ['sku' => 'TEE', 'price_gross' => 1990, 'stock_on_hand' => 12]);
        $this->seeInDatabase('products', ['id' => $tee, 'status' => 'active']);
        $teeId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE']);
        $this->seeInDatabase('price_history', ['variant_id' => $teeId, 'price_gross' => 1990, 'valid_from' => '2026-06-03 09:00:00']);

        // The refused row changed nothing, the product stays archived
        $this->seeInDatabase('product_variants', ['sku' => 'MUG', 'price_gross' => 999, 'stock_on_hand' => 3]);
        $this->seeInDatabase('products', ['id' => $mug, 'status' => 'archived']);
    }

    public function testImportRestoresAnArchivedProduct(): void
    {
        $mug = $this->createProduct('Hrnček', 'MUG', 999);
        $this->products->setStatus($mug, ProductStatus::Archived);

        (new ProductCsvImport())->apply("sku;status\nMUG;active\n");

        $this->seeInDatabase('products', ['id' => $mug, 'status' => 'active', 'deleted_at' => null]);
    }

    private function createProduct(string $name, string $sku, int $priceGross): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId],
            [Locales::default() => ['name' => $name]],
            ['sku' => $sku, 'price_gross' => $priceGross, 'stock_on_hand' => 3],
        );
    }
}
