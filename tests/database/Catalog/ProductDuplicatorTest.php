<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\PriceTiers;
use IgniterShop\Catalog\Services\ProductDuplicator;
use IgniterShop\Catalog\Services\ProductImageService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Catalog\ImageFixtures;

/**
 * @internal
 */
final class ProductDuplicatorTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ImageFixtures $fixtures;
    private ProductImages $config;
    private ProductService $products;
    private ProductDuplicator $duplicator;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures   = new ImageFixtures();
        $this->config     = $this->fixtures->config();
        $this->products   = new ProductService();
        $this->duplicator = new ProductDuplicator($this->products, new ProductImageService($this->config));
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    protected function tearDown(): void
    {
        $this->fixtures->cleanUp();

        parent::tearDown();
    }

    public function testCopiesEverythingAsADraft(): void
    {
        $categories = new CategoryService();
        $shirts     = $categories->create([], [Locales::default() => ['name' => 'Tričká']]);
        $sale       = $categories->create([], [Locales::default() => ['name' => 'Výpredaj']]);

        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $medium  = $options->createValue($size, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);

        $sourceId = $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            [Locales::default() => ['name' => 'Tričko', 'description' => '<p>Bavlna</p>', 'specs' => 'Materiál: bavlna']],
            ['sku' => 'TEE', 'price_gross' => 2490, 'stock_on_hand' => 9, 'gtin' => '5996425916680'],
        );
        $this->products->saveTranslation($sourceId, Locales::second(), ['name' => 'T-shirt']);
        model(ProductModel::class, false)->update($sourceId, ['is_made_to_measure' => 1]);
        $mediumId = $this->products->addVariant($sourceId, ['sku' => 'TEE-M', 'price_gross' => 2690, 'stock_on_hand' => 4, 'position' => 1]);
        $this->products->setOptionValues($mediumId, [$size => $medium]);
        (new PriceTiers())->save($mediumId, [['min' => 10, 'price' => 2290], ['min' => 50, 'price' => 1990]]);
        $this->products->setCategories($sourceId, [$sale, $shirts]);

        $copyId = $this->duplicator->duplicate($sourceId);

        $this->assertNotSame($sourceId, $copyId);
        $this->seeInDatabase('products', ['id' => $copyId, 'status' => 'draft', 'is_made_to_measure' => 1, 'tax_class_id' => $this->taxClassId]);

        // Names marked as copies in each locale, new slugs, the texts kept
        $this->seeInDatabase('product_translations', ['product_id' => $copyId, 'locale' => Locales::default(), 'name' => $this->copyName('Tričko'), 'slug' => Slugger::slugify($this->copyName('Tričko')), 'description' => '<p>Bavlna</p>', 'specs' => 'Materiál: bavlna']);
        $this->seeInDatabase('product_translations', ['product_id' => $copyId, 'locale' => Locales::second(), 'name' => $this->copyName('T-shirt', Locales::second()), 'slug' => Slugger::slugify($this->copyName('T-shirt', Locales::second()))]);

        // Variants with new SKUs, no stock and no GTIN
        $this->seeInDatabase('product_variants', ['product_id' => $copyId, 'sku' => 'TEE-COPY', 'is_default' => 1, 'price_gross' => 2490, 'stock_on_hand' => 0, 'gtin' => null]);
        $this->seeInDatabase('product_variants', ['product_id' => $copyId, 'sku' => 'TEE-M-COPY', 'is_default' => 0, 'price_gross' => 2690, 'position' => 1]);
        $copiedMedium = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-M-COPY']);

        $this->seeInDatabase('variant_option_values', ['variant_id' => $copiedMedium, 'option_value_id' => $medium]);
        $this->assertSame([['min' => 10, 'price' => 2290], ['min' => 50, 'price' => 1990]], (new PriceTiers())->forVariants([$copiedMedium])[$copiedMedium]);
        $this->seeInDatabase('price_history', ['variant_id' => $copiedMedium, 'price_gross' => 2690]);

        // Categories in the same order, the main one first
        $this->seeInDatabase('product_categories', ['product_id' => $copyId, 'category_id' => $sale, 'position' => 0]);
        $this->seeInDatabase('product_categories', ['product_id' => $copyId, 'category_id' => $shirts, 'position' => 1]);

        // The source is untouched
        $this->seeInDatabase('product_variants', ['product_id' => $sourceId, 'sku' => 'TEE', 'stock_on_hand' => 9]);
        $this->seeInDatabase('product_translations', ['product_id' => $sourceId, 'locale' => Locales::default(), 'slug' => 'tricko']);
    }

    public function testEveryCopyGetsFreeSkusAndSlugs(): void
    {
        $sourceId = $this->products->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Hrnček']], ['sku' => 'MUG', 'price_gross' => 900]);

        $first  = $this->duplicator->duplicate($sourceId);
        $second = $this->duplicator->duplicate($sourceId);

        $this->seeInDatabase('product_variants', ['product_id' => $first, 'sku' => 'MUG-COPY']);
        $this->seeInDatabase('product_variants', ['product_id' => $second, 'sku' => 'MUG-COPY2']);
        $this->seeInDatabase('product_translations', ['product_id' => $first, 'slug' => Slugger::slugify($this->copyName('Hrnček'))]);
        $this->seeInDatabase('product_translations', ['product_id' => $second, 'slug' => Slugger::slugify($this->copyName('Hrnček')) . '-2']);
    }

    public function testALongSkuIsShortenedToFit(): void
    {
        $sku = str_repeat('A', 64);

        $this->assertSame(str_repeat('A', 59) . '-COPY', $this->duplicator->copySku($sku));
    }

    public function testImagesAreProcessedAgainFromTheOriginals(): void
    {
        $sourceId = $this->products->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Mug']], ['sku' => 'MUG', 'price_gross' => 2490]);
        $variant  = $this->products->addVariant($sourceId, ['sku' => 'MUG-XL', 'price_gross' => 2990]);
        $images   = new ProductImageService($this->config);
        $first    = $images->upload($sourceId, $this->fixtures->jpeg(400, 300, 'a.jpg'), null, 'Mug from above');
        $second   = $images->upload($sourceId, $this->fixtures->png(360, 360, 'b.png'), $variant);

        $copyId = $this->duplicator->duplicate($sourceId);

        $copies = model(ProductImageModel::class, false)->ofProducts([$copyId]);
        $this->assertCount(2, $copies);
        $this->assertSame('Mug from above', $copies[0]->alt);
        $this->assertSame(0, $copies[0]->position);
        $this->assertSame(1, $copies[1]->position);
        $this->assertSame((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'MUG-XL-COPY']), $copies[1]->variant_id);

        // Files of their own: deleting the copy's images leaves the source's
        $this->assertNotSame($first->path, $copies[0]->path);
        $this->assertNotSame($second->path, $copies[1]->path);
        $this->assertFileExists($this->config->originalsPath . $copies[0]->path . '.jpg');
        $this->assertFileExists($this->config->originalsPath . $copies[1]->path . '.png');

        foreach ($copies as $copy) {
            $images->delete($copyId, (int) $copy->id);
        }

        $this->assertFileExists($this->config->originalsPath . $first->path . '.jpg');
        $this->assertFileExists($this->config->originalsPath . $second->path . '.png');
    }

    public function testAnImageWithoutItsOriginalIsLeftOut(): void
    {
        $sourceId = $this->products->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Mug']], ['sku' => 'MUG', 'price_gross' => 2490]);
        $image    = (new ProductImageService($this->config))->upload($sourceId, $this->fixtures->jpeg(400, 300));
        unlink($this->config->originalsPath . $image->path . '.jpg');

        $copyId = $this->duplicator->duplicate($sourceId);

        $this->seeInDatabase('products', ['id' => $copyId]);
        $this->dontSeeInDatabase('product_images', ['product_id' => $copyId]);
    }

    public function testUnknownProductIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->duplicator->duplicate(999_999);
    }

    /**
     * "Tričko" => "Tričko (kópia)", in the words of the language.
     */
    private function copyName(string $name, ?string $locale = null): string
    {
        return lang('Catalog.admin.productTools.copyName', [$name], $locale ?? Locales::default());
    }
}
