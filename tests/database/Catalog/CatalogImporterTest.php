<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Config\Factories;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Services\CatalogImporter;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;
use Tests\Support\Media\MediaFixtures;

/**
 * @internal
 */
final class CatalogImporterTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ImageFixtures $fixtures;
    private ProductImages $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = new ImageFixtures();
        $this->config   = $this->fixtures->config();
        Factories::injectMock('config', ProductImages::class, $this->config);
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();
        Factories::reset('config');

        parent::tearDown();
    }

    public function testACatalogIsImportedAndCanBeImportedAgain(): void
    {
        $image   = $this->fixtures->jpeg(600, 600, 'pen.jpg');
        $catalog = [
            'categories' => [
                ['key' => 'business', 'name' => [Locales::default() => 'Pre firmy', Locales::second() => 'For businesses']],
                ['key' => 'pens', 'parent' => 'business', 'name' => [Locales::default() => 'Perá']],
            ],
            'products' => [
                ['sku'          => 'PEN-1', 'status' => 'active', 'name' => [Locales::default() => 'Hliníkové pero'], 'description' => [Locales::default() => 'S modrou náplňou.'],
                    'price_net' => '0,78', 'categories' => ['pens'], 'images' => [basename($image)]],
                ['sku' => 'SET-1', 'name' => [Locales::default() => 'Školská sada'], 'price' => '2,50', 'stock' => 12, 'categories' => ['business']],
                ['name' => [Locales::default() => 'Bez kódu'], 'price' => '1'],
            ],
        ];

        $importer = new CatalogImporter(images: new ProductImageService($this->config));
        $stats    = $importer->import($catalog, dirname($image));

        $this->assertSame(['categories' => 2, 'created' => 2, 'updated' => 0, 'images' => 1, 'documents' => 0, 'failed' => 1], $stats);
        $this->assertCount(1, $importer->log);

        // Net 0,78 € at 23 % is 0,96 € with VAT; a given gross price is kept
        $this->seeInDatabase('product_variants', ['sku' => 'PEN-1', 'price_gross' => 96, 'track_stock' => 0]);
        $this->seeInDatabase('product_variants', ['sku' => 'SET-1', 'price_gross' => 250, 'track_stock' => 1, 'stock_on_hand' => 12]);
        $pens = (int) $this->grabFromDatabase('category_translations', 'category_id', ['name' => 'Perá']);
        $pen  = (int) $this->grabFromDatabase('product_variants', 'product_id', ['sku' => 'PEN-1']);
        $this->seeInDatabase('product_categories', ['product_id' => $pen, 'category_id' => $pens]);
        $this->seeInDatabase('category_translations', ['locale' => Locales::second(), 'name' => 'For businesses']);
        $this->seeInDatabase('products', ['id' => $pen, 'status' => 'active']);

        // Again, with a new price: matched by name and SKU, nothing repeated
        $catalog['products'][0]['price_net'] = '0,80';
        $again                               = (new CatalogImporter(images: new ProductImageService($this->config)))->import($catalog, dirname($image));

        $this->assertSame(['categories' => 2, 'created' => 0, 'updated' => 2, 'images' => 0, 'documents' => 0, 'failed' => 1], $again);
        $this->seeInDatabase('product_variants', ['sku' => 'PEN-1', 'price_gross' => 98]);
        $this->assertSame(1, $this->db->table('categories')->where('parent_id')->countAllResults() - 0);
        $this->assertSame(1, $this->db->table('product_images')->where('product_id', $pen)->countAllResults());
    }

    public function testNewCategoriesAreAppendedInFileOrderAndAnExplicitPositionMovesOne(): void
    {
        $name     = static fn (string $text): array => [Locales::default() => $text];
        $position = fn (string $label): int => (int) $this->db->table('categories c')
            ->join('category_translations t', 't.category_id = c.id')->where('t.name', $label)->get()->getRow('position');
        $import = fn (array $categories) => (new CatalogImporter(images: new ProductImageService($this->config)))->import(['categories' => $categories]);

        // The shop's menu already has two top categories, arranged by hand
        $import([['key' => 'a', 'name' => $name('Aa')], ['key' => 'b', 'name' => $name('Bb')]]);

        foreach (['Aa' => 5, 'Bb' => 2] as $label => $place) {
            $id = (int) $this->grabFromDatabase('category_translations', 'category_id', ['name' => $label]);
            $this->db->table('categories')->where('id', $id)->update(['position' => $place]);
        }

        // New ones go after the existing ones, in the order of the file; the existing ones keep their places
        $import([
            ['key' => 'y', 'name' => $name('Yy')],
            ['key' => 'a', 'name' => $name('Aa')],
            ['key' => 'x', 'name' => $name('Xx')],
            ['key' => 'b', 'name' => $name('Bb')],
        ]);

        $this->assertSame(2, $position('Bb'));
        $this->assertSame(5, $position('Aa'));
        $this->assertGreaterThan(5, $position('Yy'));
        $this->assertGreaterThan($position('Yy'), $position('Xx'));

        // An explicit position moves an existing category
        $import([['key' => 'b', 'name' => $name('Bb'), 'position' => 9]]);

        $this->assertSame(9, $position('Bb'));
        $this->assertSame(5, $position('Aa'));
    }

    public function testAMatchedCategoryKeepsItsTextsAndSlugOnReimport(): void
    {
        $default = Locales::default();
        $second  = Locales::second();
        $import  = fn (array $categories) => (new CatalogImporter(images: new ProductImageService($this->config)))->import(['categories' => $categories]);

        $import([['key' => 'pens', 'name' => [$default => 'Pens'], 'slug' => [$default => 'pens-original'], 'description' => [$default => 'From the file.'], 'meta_title' => [$default => 'Pens meta']]]);

        $id = (int) $this->grabFromDatabase('category_translations', 'category_id', ['name' => 'Pens']);
        $this->db->table('category_translations')->where('category_id', $id)->where('locale', $default)->update(['description' => 'Edited by hand.']);

        // The same category again, with other texts, another slug and a locale it did not have
        $import([['key' => 'pens', 'name' => [$default => 'Pens', $second => 'Perá'], 'slug' => [$default => 'pens-changed'], 'description' => [$default => 'Changed in the file.'], 'meta_title' => [$default => 'Changed meta']]]);

        $this->seeInDatabase('category_translations', ['category_id' => $id, 'locale' => $default, 'name' => 'Pens', 'slug' => 'pens-original', 'description' => 'Edited by hand.', 'meta_title' => 'Pens meta']);
        $this->dontSeeInDatabase('category_translations', ['category_id' => $id, 'locale' => $second]);
        $this->assertSame(1, $this->db->table('categories')->countAllResults());
    }

    public function testProductsFollowTheFileOrderInACategoryAndKeepTheirPlaceOnReimport(): void
    {
        $default = Locales::default();
        $product = static fn (string $sku): array => ['sku' => $sku, 'name' => [$default => $sku], 'price' => '1', 'categories' => ['pens']];
        $import  = fn (array $products) => (new CatalogImporter(images: new ProductImageService($this->config)))->import([
            'categories' => [['key' => 'pens', 'name' => [$default => 'Pens']]],
            'products'   => $products,
        ]);
        $order = fn (): array => array_column($this->db->table('product_categories pc')
            ->select('v.sku')
            ->join('product_variants v', 'v.product_id = pc.product_id')
            ->orderBy('pc.sort_order')->get()->getResultArray(), 'sku');

        $import([$product('C'), $product('A'), $product('B')]);
        $this->assertSame(['C', 'A', 'B'], $order());

        // Another order in the file does not move what is there; a new product goes to the end
        $import([$product('B'), $product('D'), $product('A'), $product('C')]);
        $this->assertSame(['C', 'A', 'B', 'D'], $order());
    }

    public function testVariantsWithOptionsGtinAndSpecs(): void
    {
        $green   = $this->fixtures->jpeg(600, 600, 'pen-green.jpg');
        $blue    = $this->fixtures->jpeg(600, 600, 'pen-blue.jpg');
        $catalog = [
            'options' => [[
                'code'   => 'colour',
                'name'   => [Locales::default() => 'Farba', Locales::second() => 'Colour'],
                'values' => [['code' => 'green', 'name' => [Locales::default() => 'Zelená']], ['code' => 'blue', 'name' => [Locales::default() => 'Modrá']]],
            ]],
            'products' => [[
                'sku'      => 'PEN', 'status' => 'active', 'name' => [Locales::default() => 'Hliníkové pero'], 'price' => '0,96', 'weight_g' => 14,
                'specs'    => [Locales::default() => [['Materiál', 'hliník'], ['Rozmer', 'ø10 × 137 mm']]],
                'variants' => [
                    ['sku' => 'PEN-07', 'gtin' => '5996425916680', 'options' => ['colour' => 'green'], 'images' => [basename($green)]],
                    ['sku' => 'PEN-06', 'gtin' => '1234567890123', 'options' => ['colour' => 'blue'], 'images' => [basename($blue)], 'price' => '1,10'],
                ],
            ]],
        ];

        $importer = new CatalogImporter(images: new ProductImageService($this->config));
        $stats    = $importer->import($catalog, dirname($green));

        $this->assertSame(['categories' => 0, 'created' => 1, 'updated' => 0, 'images' => 2, 'documents' => 0, 'failed' => 0], $stats);
        // A wrong check digit is left out, with a note
        $this->assertSame(['PEN-06: invalid GTIN 1234567890123, left out'], $importer->log);
        $this->seeInDatabase('product_variants', ['sku' => 'PEN-07', 'gtin' => '5996425916680', 'price_gross' => 96, 'weight_g' => 14, 'is_default' => 1]);
        $this->seeInDatabase('product_variants', ['sku' => 'PEN-06', 'gtin' => null, 'price_gross' => 110, 'is_default' => 0]);
        $this->seeInDatabase('product_translations', ['name' => 'Hliníkové pero', 'specs' => "Materiál: hliník\nRozmer: ø10 × 137 mm"]);

        $blueValue = (int) $this->grabFromDatabase('option_values', 'id', ['code' => 'blue']);
        $blueId    = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'PEN-06']);
        $this->seeInDatabase('variant_option_values', ['variant_id' => $blueId, 'option_value_id' => $blueValue]);
        $this->assertSame(1, $this->db->table('product_images')->where('variant_id', $blueId)->countAllResults());

        // Again: the option is not repeated, nothing new
        $again = (new CatalogImporter(images: new ProductImageService($this->config)))->import($catalog, dirname($green));

        $this->assertSame(['categories' => 0, 'created' => 0, 'updated' => 1, 'images' => 0, 'documents' => 0, 'failed' => 0], $again);
        $this->assertSame(1, $this->db->table('options')->where('code', 'colour')->countAllResults());
        $this->assertSame(2, $this->db->table('product_variants')->where('deleted_at')->countAllResults());
    }

    public function testKeysTheImporterDoesNotReadAreLogged(): void
    {
        $catalog = [
            'categories' => [['key' => 'pens', 'name' => [Locales::default() => 'Perá'], 'colour' => 'red']],
            'products'   => [[
                'sku'       => 'PEN', 'name' => [Locales::default() => 'Pero'], 'price' => '1',
                'wrappable' => true, // the shape of an older export; belongs under "extensions"
                'variants'  => [['sku' => 'PEN-1', 'colur' => 'green']],
            ]],
        ];

        $importer = new CatalogImporter();
        $stats    = $importer->import($catalog, withSections: false);

        $this->assertSame(0, $stats['failed']);
        $this->assertSame([
            'category pens: unknown key "colour", skipped',
            'PEN: unknown key "wrappable", skipped',
            'variant PEN-1: unknown key "colur", skipped',
        ], $importer->log);
    }

    public function testACategoryPositionIsNotReportedAsAnUnknownKey(): void
    {
        $importer = new CatalogImporter();
        $importer->import(['categories' => [['key' => 'pens', 'name' => [Locales::default() => 'Pens'], 'position' => 3]]], withSections: false);

        $this->assertSame([], $importer->log);
    }

    public function testAProductImportedWithoutVariantsTakesItsFirstVariant(): void
    {
        $old     = $this->fixtures->jpeg(600, 600, 'old.jpg');
        $new     = $this->fixtures->jpeg(600, 600, 'new.jpg');
        $service = new ProductImageService($this->config);

        (new CatalogImporter(images: $service))->import(['products' => [['sku' => 'PEN', 'name' => [Locales::default() => 'Pero'], 'price' => '1', 'images' => [basename($old)]]]], dirname($old));
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'PEN']);

        $importer = new CatalogImporter(images: $service);
        $stats    = $importer->import([
            'options'  => [['code' => 'colour', 'name' => [Locales::default() => 'Farba'], 'values' => [['code' => 'green', 'name' => [Locales::default() => 'Zelená']]]]],
            'products' => [['sku' => 'PEN', 'name' => [Locales::default() => 'Pero'], 'price' => '1', 'variants' => [['sku' => 'PEN-07', 'options' => ['colour' => 'green'], 'images' => [basename($new)]]]]],
        ], dirname($old), true);

        $this->assertSame(1, $stats['updated']);
        $this->assertSame(1, $stats['images']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'sku' => 'PEN-07']);
        $this->assertSame(1, $this->db->table('product_variants')->countAllResults());
        // The old image is replaced by the new one
        $this->assertSame(1, $this->db->table('product_images')->countAllResults());
        $this->seeInDatabase('product_images', ['variant_id' => $variantId]);
    }

    public function testAnImageOutsideTheDirectoryIsNotRead(): void
    {
        $directory = dirname($this->fixtures->jpeg(100, 100, 'inside.jpg'));
        $importer  = new CatalogImporter(images: new ProductImageService($this->config));

        $importer->import(['products' => [['sku' => 'X-1', 'name' => [Locales::default() => 'X'], 'price' => '1', 'images' => ['../../etc/passwd']]]], $directory);

        $this->assertStringContainsString('Image not found', implode("\n", $importer->log));
        $this->dontSeeInDatabase('product_images', ['id >' => 0]);
    }

    public function testAnImageInASiblingDirectoryWithTheSamePrefixIsNotRead(): void
    {
        $directory = dirname($this->fixtures->jpeg(100, 100, 'inside.jpg'));
        $sibling   = $directory . '-other';
        mkdir($sibling);
        copy($directory . '/inside.jpg', $sibling . '/outside.jpg');

        try {
            $importer = new CatalogImporter(images: new ProductImageService($this->config));
            $importer->import(['products' => [
                ['sku' => 'X-1', 'name' => [Locales::default() => 'X'], 'price' => '1', 'images' => ['../' . basename($sibling) . '/outside.jpg']],
            ]], $directory);

            $this->assertStringContainsString('Image not found', implode("\n", $importer->log));
            $this->dontSeeInDatabase('product_images', ['id >' => 0]);
        } finally {
            unlink($sibling . '/outside.jpg');
            rmdir($sibling);
        }
    }

    public function testWithoutADirectoryAnAbsoluteImagePathIsNotRead(): void
    {
        $outside = (string) tempnam(sys_get_temp_dir(), 'import');
        copy($this->fixtures->jpeg(100, 100, 'inside.jpg'), $outside);

        try {
            $importer = new CatalogImporter(images: new ProductImageService($this->config));
            $importer->import(['products' => [['sku' => 'X-1', 'name' => [Locales::default() => 'X'], 'price' => '1', 'images' => [$outside]]]]);

            $this->assertStringContainsString('Image not found', implode("\n", $importer->log));
            $this->dontSeeInDatabase('product_images', ['id >' => 0]);
        } finally {
            unlink($outside);
        }
    }

    public function testDocumentsAreAddedOnceFromInsideTheDirectory(): void
    {
        $files     = new MediaFixtures();
        $manual    = $files->pdf('pen-manual.pdf');
        $directory = dirname($manual);
        $files->text('notes.txt');
        $media   = new MediaService($files->config());
        $catalog = ['products' => [[
            'sku'       => 'DOC-1', 'name' => [Locales::default() => 'Pero s návodom'], 'price' => '1',
            'documents' => [
                ['file' => 'pen-manual.pdf', 'title' => [Locales::second() => 'Manual', Locales::default() => 'Návod'], 'public' => true],
                ['file' => 'notes.txt', 'public' => false],
                'notes.txt',
                ['file' => '../../../../.env'],
                ['file' => 'missing.pdf'],
            ],
        ]]];

        try {
            $importer = new CatalogImporter(images: new ProductImageService($this->config), media: $media);
            $stats    = $importer->import($catalog, $directory);

            $this->assertSame(2, $stats['documents']);
            $this->assertSame(0, $stats['failed']);
            $this->assertStringContainsString('Document not found: ../../../../.env', implode("\n", $importer->log));
            $this->assertStringContainsString('Document not found: missing.pdf', implode("\n", $importer->log));

            $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['sku' => 'DOC-1']);
            $this->seeInDatabase('media', ['source' => 'product', 'source_id' => $productId, 'original_name' => 'pen-manual.pdf', 'title' => 'Návod', 'is_public' => 1, 'mime' => 'application/pdf']);
            $this->seeInDatabase('media', ['source' => 'product', 'source_id' => $productId, 'original_name' => 'notes.txt', 'title' => null, 'is_public' => 0]);

            // Again: nothing repeated
            $again = (new CatalogImporter(images: new ProductImageService($this->config), media: $media))->import($catalog, $directory);
            $this->assertSame(0, $again['documents']);
            $this->assertSame(2, $this->db->table('media')->where('source_id', $productId)->countAllResults());
            $this->assertCount(2, $files->storedFiles());
        } finally {
            $files->cleanUp();
        }
    }
}
