<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use CodeIgniter\Test\CIUnitTestCase;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Services\ProductCsvExport;
use IgniterShop\Catalog\Services\ProductCsvImport;

/**
 * Reading the file and comparing it with the catalog, without a database.
 *
 * @internal
 */
final class ProductCsvImportTest extends CIUnitTestCase
{
    private ProductCsv $config;
    private ProductCsvImport $import;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = new ProductCsv();
        $this->import = new ProductCsvImport($this->config);
    }

    public function testReadsTheExportWithItsBomAndSemicolons(): void
    {
        $rows = $this->import->parse(ProductCsvExport::BOM . "sku;name;status;price;stock;gtin;categories\r\nTEE-1;\"Tričko; biele\";active;24,90;7;;Oblečenie\r\nTEE-2;Mikina;draft;;;;\r\n");

        $this->assertSame([
            ['line' => 2, 'sku' => 'TEE-1', 'price' => '24,90', 'stock' => '7', 'status' => 'active'],
            ['line' => 3, 'sku' => 'TEE-2', 'price' => '', 'stock' => '', 'status' => 'draft'],
        ], $rows);
    }

    public function testColumnsInAnyOrderWithCommasAndBlankLines(): void
    {
        $rows = $this->import->parse("Price,SKU\n\n12.50,MUG-1\n");

        $this->assertSame([
            ['line' => 3, 'sku' => 'MUG-1', 'price' => '12.50', 'stock' => null, 'status' => null],
        ], $rows);
    }

    public function testAHeaderWithoutSkuIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->import->parse("name;price\nTričko;10\n");
    }

    public function testAHeaderWithNothingToUpdateIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->import->parse("sku;name\nTEE-1;Tričko\n");
    }

    public function testAnEmptyFileIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->import->parse("sku;price\n");
    }

    public function testTooManyRowsAreRefused(): void
    {
        $this->config->maxRows = 2;

        try {
            $this->import->parse("sku;price\nA;1\nB;2\nC;3\n");
            $this->fail('The file should be refused.');
        } catch (CatalogValidationException $e) {
            $this->assertSame(lang('Catalog.admin.csv.errors.tooManyRows', [2]), $e->getErrors()['file']);
        }
    }

    public function testATooLargeFileIsRefused(): void
    {
        $this->config->maxBytes = 10;

        $this->expectException(CatalogValidationException::class);

        $this->import->parse("sku;price\nTEE-1;24,90\n");
    }

    public function testDiffTellsOldAndNewValues(): void
    {
        $changes = $this->import->diff([
            ['line' => 2, 'sku' => 'tee-1', 'price' => '19,90 €', 'stock' => '12', 'status' => 'Archived'],
            ['line' => 3, 'sku' => 'TEE-2', 'price' => '10,00', 'stock' => '3', 'status' => ''],
        ], [
            'tee-1' => ['variantId' => 1, 'productId' => 10, 'price' => 2490, 'stock' => 7, 'trackStock' => true, 'status' => 'active'],
            'tee-2' => ['variantId' => 2, 'productId' => 11, 'price' => 1000, 'stock' => 3, 'trackStock' => true, 'status' => 'draft'],
        ]);

        $this->assertSame([2490, 1990], $changes[0]['price']);
        $this->assertSame([7, 12], $changes[0]['stock']);
        $this->assertSame(['active', 'archived'], $changes[0]['status']);
        $this->assertSame([], $changes[0]['errors']);
        // Nothing differs on the second row
        $this->assertNull($changes[1]['price']);
        $this->assertNull($changes[1]['stock']);
        $this->assertNull($changes[1]['status']);
        $this->assertSame([], $changes[1]['errors']);
    }

    public function testDiffReportsErrorsPerRow(): void
    {
        $current = [
            'tee-1' => ['variantId' => 1, 'productId' => 10, 'price' => 2490, 'stock' => 7, 'trackStock' => true, 'status' => 'active'],
            'tee-2' => ['variantId' => 2, 'productId' => 10, 'price' => 2490, 'stock' => 0, 'trackStock' => false, 'status' => 'active'],
            'mug-1' => ['variantId' => 3, 'productId' => 11, 'price' => 500, 'stock' => 1, 'trackStock' => true, 'status' => 'active'],
        ];

        $changes = $this->import->diff([
            ['line' => 2, 'sku' => '', 'price' => '1', 'stock' => null, 'status' => null],
            ['line' => 3, 'sku' => 'NOPE', 'price' => '1', 'stock' => null, 'status' => null],
            ['line' => 4, 'sku' => 'TEE-1', 'price' => '24,999', 'stock' => '1.5', 'status' => 'sold'],
            ['line' => 5, 'sku' => 'TEE-1', 'price' => '1', 'stock' => null, 'status' => null],
            ['line' => 6, 'sku' => 'TEE-2', 'price' => '0', 'stock' => '4', 'status' => null],
            ['line' => 7, 'sku' => 'MUG-1', 'price' => null, 'stock' => null, 'status' => 'draft'],
        ], $current);

        $this->assertSame([lang('Catalog.admin.csv.errors.skuMissing')], $changes[0]['errors']);
        $this->assertSame([lang('Catalog.admin.csv.errors.skuUnknown')], $changes[1]['errors']);
        $this->assertSame([
            lang('Catalog.admin.csv.errors.price'),
            lang('Catalog.admin.csv.errors.stock'),
            lang('Catalog.admin.csv.errors.status', ['draft,active,archived']),
        ], $changes[2]['errors']);
        $this->assertSame([lang('Catalog.admin.csv.errors.skuTwice', [4])], $changes[3]['errors']);
        $this->assertSame([lang('Catalog.admin.csv.errors.price'), lang('Catalog.admin.csv.errors.stockNotTracked')], $changes[4]['errors']);
        $this->assertSame([], $changes[5]['errors']);
        $this->assertSame(['active', 'draft'], $changes[5]['status']);
        $this->assertNull($changes[5]['price']);
    }

    public function testConflictingStatusesOfOneProduct(): void
    {
        $current = [
            'tee-s' => ['variantId' => 1, 'productId' => 10, 'price' => 100, 'stock' => 0, 'trackStock' => true, 'status' => 'active'],
            'tee-m' => ['variantId' => 2, 'productId' => 10, 'price' => 100, 'stock' => 0, 'trackStock' => true, 'status' => 'active'],
            'tee-l' => ['variantId' => 3, 'productId' => 10, 'price' => 100, 'stock' => 0, 'trackStock' => true, 'status' => 'active'],
        ];

        $changes = $this->import->diff([
            ['line' => 2, 'sku' => 'TEE-S', 'price' => null, 'stock' => null, 'status' => 'draft'],
            ['line' => 3, 'sku' => 'TEE-M', 'price' => null, 'stock' => null, 'status' => 'draft'],
            ['line' => 4, 'sku' => 'TEE-L', 'price' => null, 'stock' => null, 'status' => 'archived'],
        ], $current);

        $this->assertSame(['active', 'draft'], $changes[0]['status']);
        // The same status again is no second change
        $this->assertNull($changes[1]['status']);
        $this->assertSame([], $changes[1]['errors']);
        $this->assertSame([lang('Catalog.admin.csv.errors.statusConflict')], $changes[2]['errors']);
    }

    public function testExportCellsAreNotFormulas(): void
    {
        $this->assertSame("'=1+1", ProductCsvExport::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", ProductCsvExport::cell('@SUM(A1)'));
        $this->assertSame('Tričko', ProductCsvExport::cell('Tričko'));
        $this->assertSame('', ProductCsvExport::cell(''));
    }
}
