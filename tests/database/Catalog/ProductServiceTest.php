<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class ProductServiceTest extends DatabaseTestCase
{
    protected $seed                          = TaxRatesSeeder::class;
    protected array $testsWithoutTransaction = [
        'testExplicitSlugThatIsTakenIsRefused',
        'testSetCategoriesWithUnknownCategoryRollsBack',
        'testInvalidVariantRollsBackTheWholeProduct',
        'testTaxClassInUseCannotBeDeleted',
    ];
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

    public function testCreateMakesProductTranslationsAndDefaultVariant(): void
    {
        Time::setTestNow('2026-05-01 09:00:00');

        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $this->seeInDatabase('products', ['id' => $productId, 'status' => 'draft', 'tax_class_id' => $this->taxClassId]);
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'slug' => 'tricko-luka']);
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second(), 'slug' => 'luka-t-shirt']);
        $this->seeInDatabase('product_variants', ['product_id' => $productId, 'sku' => 'TRICKO-1', 'price_gross' => 2490, 'is_default' => 1]);

        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 2490, 'valid_from' => '2026-05-01 09:00:00']);
    }

    public function testProductReadsBackWithTranslationsAndVariants(): void
    {
        $productId = $this->createProduct('Tričko Lúka', 'TRICKO-1', 2490);

        $product  = model(ProductModel::class, false)->withAllTranslations()->find($productId);
        $variants = model(ProductVariantModel::class, false)->where('product_id', $productId)->findAll();

        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame('Tričko Lúka', $product->translate(Locales::default())->name);
        $this->assertSame('luka-t-shirt', $product->translate(Locales::second())->slug);
        $this->assertCount(1, $variants);
        $this->assertTrue($variants[0]->is_default);
        $this->assertSame(2490, $variants[0]->price_gross);
    }

    public function testSlugIsUniquePerLocale(): void
    {
        $first  = $this->createProduct('Šál', 'SAL-1', 1500);
        $second = $this->createProduct('Šál', 'SAL-2', 1500);
        $third  = $this->createProduct('Šál', 'SAL-3', 1500);

        $this->seeInDatabase('product_translations', ['product_id' => $first, 'locale' => Locales::default(), 'slug' => 'sal']);
        $this->seeInDatabase('product_translations', ['product_id' => $second, 'locale' => Locales::default(), 'slug' => 'sal-2']);
        $this->seeInDatabase('product_translations', ['product_id' => $third, 'locale' => Locales::default(), 'slug' => 'sal-3']);
    }

    public function testSameSlugMayExistInAnotherLocale(): void
    {
        $productId = $this->products->create(
            ['tax_class_id' => $this->taxClassId],
            [Locales::default() => ['name' => 'Luka'], Locales::second() => ['name' => 'Luka']],
            ['sku' => 'K-1', 'price_gross' => 100],
        );

        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'slug' => 'luka']);
        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::second(), 'slug' => 'luka']);
    }

    public function testExplicitSlugThatIsTakenIsRefused(): void
    {
        $this->createProduct('Šál', 'SAL-1', 1500);

        try {
            $this->products->create(
                ['tax_class_id' => $this->taxClassId],
                [Locales::default() => ['name' => 'Iný šál', 'slug' => 'Šál']],
                ['sku' => 'SAL-2', 'price_gross' => 1500],
            );
            $this->fail('A taken slug was accepted.');
        } catch (CatalogValidationException $e) {
            $this->assertArrayHasKey('slug', $e->getErrors());
        }

        // Nothing of the refused product is left behind.
        $this->seeNumRecords(1, 'products', []);
        $this->dontSeeInDatabase('product_variants', ['sku' => 'SAL-2']);
    }

    public function testDefaultLocaleIsRequired(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->products->create(
            ['tax_class_id' => $this->taxClassId],
            [Locales::second() => ['name' => 'Scarf']],
            ['sku' => 'SAL-1', 'price_gross' => 1500],
        );
    }

    public function testInvalidVariantRollsBackTheWholeProduct(): void
    {
        $this->createProduct('Šál', 'SAL-1', 1500);

        try {
            $this->createProduct('Čiapka', 'SAL-1', 900);
            $this->fail('A duplicate SKU was accepted.');
        } catch (CatalogValidationException $e) {
            $this->assertArrayHasKey('sku', $e->getErrors());
        }

        $this->seeNumRecords(1, 'products', []);
        $this->dontSeeInDatabase('product_translations', ['slug' => 'ciapka']);
    }

    public function testNegativePriceIsRefused(): void
    {
        try {
            $this->createProduct('Šál', 'SAL-1', -1);
            $this->fail('A negative price was accepted.');
        } catch (CatalogValidationException $e) {
            $this->assertArrayHasKey('price_gross', $e->getErrors());
        }
    }

    public function testUnknownTaxClassIsRefused(): void
    {
        $this->expectException(CatalogValidationException::class);

        $this->products->create(
            ['tax_class_id' => 999_999],
            [Locales::default() => ['name' => 'Šál']],
            ['sku' => 'SAL-1', 'price_gross' => 1500],
        );
    }

    public function testChangingPriceWritesHistory(): void
    {
        Time::setTestNow('2026-05-01 09:00:00');
        $this->createProduct('Šál', 'SAL-1', 1500);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SAL-1']);

        Time::setTestNow('2026-05-10 09:00:00');
        $this->products->changePrice($variantId, 1200);

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'price_gross' => 1200]);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 1200, 'valid_from' => '2026-05-10 09:00:00']);
        $this->seeNumRecords(2, 'price_history', ['variant_id' => $variantId]);
    }

    public function testSavingTheSamePriceWritesNoHistory(): void
    {
        $this->createProduct('Šál', 'SAL-1', 1500);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SAL-1']);

        $this->products->changePrice($variantId, 1500);
        model(ProductVariantModel::class, false)->update($variantId, ['weight_g' => 250]);

        $this->seeNumRecords(1, 'price_history', ['variant_id' => $variantId]);
    }

    public function testPriceChangeThroughTheModelIsRecordedToo(): void
    {
        $this->createProduct('Šál', 'SAL-1', 1500);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SAL-1']);

        model(ProductVariantModel::class, false)->update($variantId, ['price_gross' => 1700]);

        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 1700]);
    }

    public function testAddVariantIsNotDefault(): void
    {
        $productId = $this->createProduct('Tričko', 'TRICKO-S', 2490);

        $variantId = $this->products->addVariant($productId, ['sku' => 'TRICKO-M', 'price_gross' => 2590]);

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'is_default' => 0, 'product_id' => $productId]);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 2590]);
        $this->assertSame('TRICKO-S', model(ProductVariantModel::class, false)->defaultFor($productId)?->sku);
    }

    public function testSaveTranslationKeepsSlugWhenNameChanges(): void
    {
        $productId = $this->createProduct('Šál', 'SAL-1', 1500);

        $this->products->saveTranslation($productId, Locales::default(), ['name' => 'Zimný šál']);

        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'name' => 'Zimný šál', 'slug' => 'sal']);
    }

    public function testSaveTranslationWithNewSlug(): void
    {
        $productId = $this->createProduct('Šál', 'SAL-1', 1500);

        $this->products->saveTranslation($productId, Locales::default(), ['slug' => 'zimny-sal']);
        // Re-saving its own slug is not a conflict.
        $this->products->saveTranslation($productId, Locales::default(), ['slug' => 'zimny-sal']);

        $this->seeInDatabase('product_translations', ['product_id' => $productId, 'locale' => Locales::default(), 'slug' => 'zimny-sal']);
    }

    public function testUnsupportedLocaleIsRefused(): void
    {
        $productId = $this->createProduct('Šál', 'SAL-1', 1500);

        $this->expectException(CatalogValidationException::class);

        $this->products->saveTranslation($productId, 'de', ['name' => 'Schal']);
    }

    public function testSoftDeleteKeepsProductAndVariants(): void
    {
        $productId = $this->createProduct('Šál', 'SAL-1', 1500);
        $products  = model(ProductModel::class, false);

        $products->delete($productId);

        $this->assertNull($products->find($productId));
        $this->seeInDatabase('products', ['id' => $productId]);
        $this->seeInDatabase('product_variants', ['sku' => 'SAL-1', 'deleted_at' => null]);
    }

    public function testSetCategoriesReplacesAndOrders(): void
    {
        $categories = new CategoryService();
        $shirts     = $categories->create([], [Locales::default() => ['name' => 'Tričká']]);
        $sale       = $categories->create([], [Locales::default() => ['name' => 'Výpredaj']]);
        $productId  = $this->createProduct('Tričko', 'TRICKO-1', 2490);

        $this->products->setCategories($productId, [$shirts, $sale]);
        $this->products->setCategories($productId, [$sale]);

        $this->seeNumRecords(1, 'product_categories', ['product_id' => $productId]);
        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $sale, 'position' => 0]);
    }

    public function testSetCategoriesWithUnknownCategoryRollsBack(): void
    {
        $productId = $this->createProduct('Tričko', 'TRICKO-1', 2490);
        $sale      = (new CategoryService())->create([], [Locales::default() => ['name' => 'Výpredaj']]);
        $this->products->setCategories($productId, [$sale]);

        try {
            $this->products->setCategories($productId, [999_999]);
            $this->fail('An unknown category was accepted.');
        } catch (DatabaseException) {
            // The foreign key refused it.
        }

        $this->seeInDatabase('product_categories', ['product_id' => $productId, 'category_id' => $sale]);
    }

    public function testTaxClassInUseCannotBeDeleted(): void
    {
        $this->createProduct('Šál', 'SAL-1', 1500);

        $this->expectException(DatabaseException::class);

        $this->db->table('tax_classes')->where('id', $this->taxClassId)->delete();
    }

    public function testMadeToMeasureByProductAndVariant(): void
    {
        $custom   = $this->createProduct('Tailored jacket', 'JACKET-1', 49000);
        $standard = $this->createProduct('Linen tote', 'TOTE-1', 1900);
        model(ProductModel::class, false)->update($custom, ['is_made_to_measure' => 1]);
        $extra = $this->products->addVariant($custom, ['sku' => 'STOL-2', 'price_gross' => 59000]);

        $this->assertTrue($this->products->isMadeToMeasure($custom));
        $this->assertFalse($this->products->isMadeToMeasure($standard));
        $this->assertFalse($this->products->isMadeToMeasure(999_999));

        $this->assertTrue($this->products->isVariantMadeToMeasure($extra));
        $this->assertFalse($this->products->isVariantMadeToMeasure((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TOTE-1'])));
        $this->assertFalse($this->products->isVariantMadeToMeasure(999_999));

        // Still answered for a deleted variant and an archived product, as an old order needs.
        $this->products->deleteVariant($extra);
        model(ProductModel::class, false)->delete($custom);

        $this->assertTrue($this->products->isVariantMadeToMeasure($extra));
        $this->assertTrue($this->products->isMadeToMeasure($custom));
    }

    public function testProductEntityCastsTheFlag(): void
    {
        $productId = $this->createProduct('Tailored jacket', 'JACKET-1', 49000);
        model(ProductModel::class, false)->update($productId, ['is_made_to_measure' => 1]);

        $product = model(ProductModel::class, false)->find($productId);

        $this->assertInstanceOf(Product::class, $product);
        $this->assertTrue($product->is_made_to_measure);
    }

    private function createProduct(string $name, string $sku, int $price): int
    {
        $translations = [Locales::default() => ['name' => $name]];

        if ($name === 'Tričko Lúka') {
            $translations[Locales::second()] = ['name' => 'Lúka T-shirt'];
        }

        return $this->products->create(
            ['tax_class_id' => $this->taxClassId],
            $translations,
            ['sku' => $sku, 'price_gross' => $price, 'stock_on_hand' => 10],
        );
    }

    public function testTheRecommendedOrderOfACategory(): void
    {
        $categories  = new CategoryService();
        $hats        = $categories->create([], [Locales::default() => ['name' => 'Čiapky']]);
        $sale        = $categories->create([], [Locales::default() => ['name' => 'Výpredaj']]);
        $taxClassId  = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $make        = fn (string $sku): int => $this->products->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => $sku]], ['sku' => $sku, 'price_gross' => 100]);
        [$a, $b, $c] = [$make('A'), $make('B'), $make('C')];

        // A product added to a category goes to the end of its order
        $this->products->setCategories($a, [$hats]);
        $this->products->setCategories($b, [$hats]);
        $this->products->addToCategory([$c], $hats);
        $this->assertSame([$a, $b, $c], $this->orderOf($hats));

        $this->products->orderInCategory($hats, [$c, $a]);
        $this->assertSame([$c, $a, $b], $this->orderOf($hats));

        // Changing a product's categories keeps its place in those it stays in
        $this->products->setCategories($c, [$sale, $hats]);
        $this->assertSame([$c, $a, $b], $this->orderOf($hats));
        $this->seeInDatabase('product_categories', ['product_id' => $c, 'category_id' => $sale, 'position' => 0, 'sort_order' => 0]);
    }

    /**
     * @return list<int>
     */
    private function orderOf(int $categoryId): array
    {
        $rows = $this->db->table('product_categories')->select('product_id')->where('category_id', $categoryId)
            ->orderBy('sort_order', 'ASC')->orderBy('product_id', 'ASC')->get()->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
    }
}
