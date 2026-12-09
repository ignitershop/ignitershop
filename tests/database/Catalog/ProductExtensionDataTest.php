<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Config\Services;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use IgniterShop\Catalog\Services\CatalogExporter;
use IgniterShop\Catalog\Services\CatalogImporter;
use IgniterShop\Catalog\Services\ProductDuplicator;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\FakeProductExtension;

/**
 * The product extensions take part in copying, exporting and importing a
 * product; the Catalog never names their data.
 *
 * @internal
 */
final class ProductExtensionDataTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        FakeProductExtension::reset();

        $config                    = new Catalog();
        $config->productExtensions = [FakeProductExtension::class];
        Services::injectMock('productExtensions', new ProductExtensionRegistry($config));

        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        FakeProductExtension::reset();
        Services::resetSingle('productExtensions');

        parent::tearDown();
    }

    public function testTheCopyGetsWhatEachExtensionCopies(): void
    {
        $sourceId                                = $this->product('PEN');
        FakeProductExtension::$mottos[$sourceId] = 'Carpe diem';

        $copyId = (new ProductDuplicator())->duplicate($sourceId);

        $this->assertSame('Carpe diem (copy)', FakeProductExtension::$mottos[$copyId]);

        // Nothing to copy: nothing set
        $plainId = $this->product('PLAIN');
        $copyId  = (new ProductDuplicator())->duplicate($plainId);

        $this->assertArrayNotHasKey($copyId, FakeProductExtension::$mottos);
    }

    public function testTheExportCarriesTheDataUnderTheKeyAndTheImportHandsItBack(): void
    {
        $penId                                = $this->product('PEN');
        FakeProductExtension::$mottos[$penId] = 'Carpe diem';
        $plainId                              = $this->product('PLAIN');

        $products = array_column((new CatalogExporter())->export(sections: false)['catalog']['products'], null, 'sku');

        $this->assertSame(['fake' => ['motto' => 'Carpe diem']], $products['PEN']['extensions']);
        $this->assertArrayNotHasKey('extensions', $products['PLAIN']);
        $this->assertArrayNotHasKey('motto', $products['PEN']);

        // Back into the shop: the plain one gets a motto, the pen a new
        // one, an unknown key is logged
        FakeProductExtension::reset();
        $products['PLAIN']['extensions'] = ['fake' => ['motto' => 'Carpe noctem'], 'unknown' => ['a' => 1]];
        $products['PEN']['extensions']   = ['fake' => ['motto' => 'Memento']];

        $importer = new CatalogImporter();
        $stats    = $importer->import(['products' => array_values($products)], withSections: false);

        $this->assertSame(0, $stats['failed']);
        $this->assertSame(2, $stats['updated']);
        $this->assertSame('Memento', FakeProductExtension::$mottos[$penId]);
        $this->assertSame('Carpe noctem', FakeProductExtension::$mottos[$plainId]);
        $this->assertCount(1, array_filter($importer->log, static fn (string $line): bool => str_contains($line, 'extensions.unknown')));
    }

    private function product(string $sku): int
    {
        return (new ProductService())->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Produkt ' . $sku]],
            ['sku' => $sku, 'price_gross' => 1500, 'stock_on_hand' => 1],
        );
    }
}
