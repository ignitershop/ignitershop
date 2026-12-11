<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Libraries\ProductExtensionRegistry;
use IgniterShop\Catalog\Services\CatalogExporter;
use IgniterShop\Catalog\Services\CatalogImporter;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\FakeProductExtension;
use Tests\Support\Catalog\ImageFixtures;

/**
 * @internal
 */
final class CatalogExporterTest extends DatabaseTestCase
{
    /**
     * Every table the catalog lives in, emptied to stand for a new shop.
     */
    private const array CATALOG_TABLES = [
        'product_images', 'product_variant_price_tiers', 'variant_option_values', 'stock_movements', 'price_history',
        'product_variants', 'product_categories', 'product_translations', 'product_slug_redirects', 'products',
        'category_translations', 'category_slug_redirects', 'categories',
        'option_value_translations', 'option_values', 'option_translations', 'options',
    ];

    protected $seed = TaxRatesSeeder::class;
    private ImageFixtures $fixtures;
    private ProductImages $config;
    private string $out;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new ImageFixtures();
        $this->config   = $this->fixtures->config();
        Factories::injectMock('config', ProductImages::class, $this->config);
        $this->out = $this->fixtures->root() . 'export/';

        // One product extension, whatever the installation registers
        FakeProductExtension::reset();
        $catalog                    = new Catalog();
        $catalog->productExtensions = [FakeProductExtension::class];
        Services::injectMock('productExtensions', new ProductExtensionRegistry($catalog));
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();
        Factories::reset('config');
        FakeProductExtension::reset();
        Services::resetSingle('productExtensions');

        parent::tearDown();
    }

    public function testAnExportImportedIntoAnEmptyShopGivesTheSameCatalog(): void
    {
        $photo  = $this->fixtures->jpeg(600, 600, 'photo.jpg');
        $render = $this->fixtures->jpeg(600, 600, 'render.jpg');
        $green  = $this->fixtures->jpeg(600, 600, 'green.jpg');

        $catalog = [
            'categories' => [
                ['key' => 'home', 'name' => [Locales::default() => 'Do domácnosti', Locales::second() => 'Home'], 'slug' => [Locales::default() => 'domov', Locales::second() => 'home'], 'meta_title' => [Locales::default() => 'Doplnky do domácnosti']],
                ['key' => 'kitchen', 'parent' => 'home', 'name' => [Locales::default() => 'Kuchyňa']],
                ['key' => 'business', 'name' => [Locales::default() => 'Pre firmy'], 'business' => true],
                ['key' => 'pots', 'parent' => 'kitchen', 'name' => [Locales::default() => 'Hrnce'], 'position' => 4],
                ['key' => 'pans', 'parent' => 'kitchen', 'name' => [Locales::default() => 'Panvice'], 'position' => 1],
            ],
            'options' => [
                ['code' => 'finish', 'name' => [Locales::default() => 'Prevedenie', Locales::second() => 'Finish'], 'values' => [
                    ['code' => 'plain', 'name' => [Locales::default() => 'Hotové']],
                    ['code' => 'text', 'name' => [Locales::default() => 'S vlastným textom'], 'swatch' => '#8f5c3a'],
                ]],
            ],
            'products' => [
                [
                    'sku'              => 'COASTER-PLAIN',
                    'status'           => 'active',
                    'extensions'       => ['fake' => ['motto' => 'Carpe diem']],
                    'name'             => [Locales::default() => 'Podtácky', Locales::second() => 'Coasters'],
                    'badge'            => [Locales::default() => 'Novinka'],
                    'slug'             => [Locales::default() => 'podtacky', Locales::second() => 'coasters'],
                    'meta_description' => [Locales::default() => 'Cork coasters.'],
                    'specs'            => [Locales::default() => [['Material', 'cork']]],
                    'categories'       => ['kitchen', 'business'],
                    'images'           => [
                        ['file' => basename($photo), 'kind' => 'ai', 'alt' => 'Podtácky na stole'],
                        ['file' => basename($render), 'kind' => 'render'],
                    ],
                    'variants' => [
                        ['sku'      => 'COASTER-PLAIN', 'price' => '29.00', 'availability' => 'made_to_order', 'lead_time_days' => 5, 'options' => ['finish' => 'plain'],
                            'tiers' => [['min' => 10, 'price' => '25.00']]],
                        ['sku'       => 'COASTER-TEXT', 'price' => '34.00', 'availability' => 'personalized', 'lead_time_days' => 7, 'options' => ['finish' => 'text'],
                            'images' => [basename($green)]],
                    ],
                ],
                ['sku' => 'RINGS', 'status' => 'active', 'made_to_measure' => true, 'name' => [Locales::default() => 'Tanierik na obrúčky'], 'price' => '29.00', 'stock' => 3, 'weight_g' => 120, 'categories' => ['home']],
                ['sku' => 'DRAFT', 'name' => [Locales::default() => 'Koncept'], 'price' => '1.00'],
            ],
        ];

        $stats = (new CatalogImporter(images: new ProductImageService($this->config)))->import($catalog, dirname($photo));
        $this->assertSame(0, $stats['failed']);

        $first = (new CatalogExporter())->export();

        // Only active products by default; drafts come with $all
        $this->assertSame(['COASTER-PLAIN', 'RINGS'], array_column($first['catalog']['products'], 'sku'));
        $this->assertCount(3, (new CatalogExporter())->export(true)['catalog']['products']);

        $coaster = $first['catalog']['products'][0];
        // The product extension's data, under its key
        $this->assertSame(['fake' => ['motto' => 'Carpe diem']], $coaster['extensions']);
        $this->assertArrayNotHasKey('extensions', $first['catalog']['products'][1]);
        $this->assertSame([Locales::default() => 'podtacky', Locales::second() => 'coasters'], $coaster['slug']);
        $this->assertSame(['file' => 'images/products/coaster-plain-1.jpg', 'kind' => 'ai', 'alt' => 'Podtácky na stole'], $coaster['images'][0]);
        $this->assertSame('render', $coaster['images'][1]['kind']);
        $this->assertSame([['min' => 10, 'price' => '25.00']], $coaster['variants'][0]['tiers']);
        $this->assertSame('personalized', $coaster['variants'][1]['availability']);
        $this->assertCount(1, $coaster['variants'][1]['images']);
        // Parents before their children
        $this->assertSame(['domov', 'pre-firmy', 'kuchyna', 'panvice', 'hrnce'], array_column($first['catalog']['categories'], 'key'));
        $this->assertSame([0, 1, 0, 1, 4], array_column($first['catalog']['categories'], 'position'));
        $this->assertTrue($first['catalog']['categories'][1]['business']);
        $this->assertCount(3, $first['files']);

        $this->write($first);
        $this->emptyCatalog();

        // A new shop: everything comes back from the directory alone
        $stats = (new CatalogImporter(images: new ProductImageService($this->config)))->import($first['catalog'], $this->out);
        $this->assertSame(0, $stats['failed']);
        $this->assertSame(3, $stats['images']);

        $second = (new CatalogExporter())->export();
        $this->assertSame($first['catalog'], $second['catalog']);
    }

    /**
     * @param array{catalog: array<string, mixed>, files: array<string, string>} $export
     */
    private function write(array $export): void
    {
        foreach ($export['files'] as $target => $source) {
            $path = $this->out . $target;

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0o755, true);
            }

            copy($source, $path);
        }
    }

    private function emptyCatalog(): void
    {
        $this->db->disableForeignKeyChecks();

        foreach (self::CATALOG_TABLES as $table) {
            if ($this->db->tableExists($table)) {
                $this->db->table($table)->where('1 = 1', null, false)->delete();
            }
        }

        $this->db->enableForeignKeyChecks();
    }
}
