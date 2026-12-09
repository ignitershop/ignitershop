<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class AdminVariantsTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $productId;
    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-03-01 08:00:00');
        $taxClassId      = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Tričko']], ['sku' => 'TRICKO-1', 'price_gross' => 2490]);
        $this->variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/products/' . $this->productId . '/variants/new');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testEditFormShowsEurosAndHistory(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId . '/variants/' . $this->variantId);

        $result->assertOK();
        $result->assertSeeInField('price', '24,90');
        $result->assertSee('2026-03-01 08:00:00');
    }

    public function testPriceChangeWritesHistory(): void
    {
        Time::setTestNow('2026-03-15 12:00:00');

        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['price' => '19,90']));

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 1990, 'stock_on_hand' => 4, 'compare_at_price_gross' => 2990, 'weight_g' => 180]);
        $this->seeInDatabase('price_history', ['variant_id' => $this->variantId, 'price_gross' => 2490, 'valid_from' => '2026-03-01 08:00:00']);
        $this->seeInDatabase('price_history', ['variant_id' => $this->variantId, 'price_gross' => 1990, 'valid_from' => '2026-03-15 12:00:00']);
    }

    public function testSavingWithoutAPriceChangeWritesNoHistory(): void
    {
        $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['price' => '24.90', 'stock_on_hand' => '9']))->assertRedirect();

        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'stock_on_hand' => 9]);
        $this->assertSame(1, $this->countRows('price_history', ['variant_id' => $this->variantId]));
    }

    public function testInvalidVariantReRendersTheForm(): void
    {
        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['price' => '-5', 'sku' => '']));

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.formHasErrors'));
        $result->assertSeeInField('price', '-5');
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 2490, 'sku' => 'TRICKO-1']);
        $this->assertSame(1, $this->countRows('price_history', ['variant_id' => $this->variantId]));
    }

    public function testAdminAddsAVariantWithOptionValues(): void
    {
        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $medium  = $options->createValue($size, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);

        $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId . '/variants/new')->assertSee('Veľkosť');

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/variants', $this->variantForm([
            'sku'     => 'TRICKO-M',
            'price'   => '26',
            'options' => [(string) $size => (string) $medium],
        ]));

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        // Back on the variants tab
        $result->assertSessionHas('tab', 'variants');
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-M']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'product_id' => $this->productId, 'price_gross' => 2600, 'is_default' => 0]);
        $this->seeInDatabase('variant_option_values', ['variant_id' => $variantId, 'option_value_id' => $medium]);
        $this->seeInDatabase('price_history', ['variant_id' => $variantId, 'price_gross' => 2600]);

        $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId)->assertSee('Veľkosť: M');
    }

    public function testANewVariantWithoutSkuGetsOneFromTheProductAndItsValues(): void
    {
        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $medium  = $options->createValue($size, ['code' => 'm'], [Locales::default() => ['name' => 'M']]);
        $url     = 'admin/catalog/products/' . $this->productId . '/variants';

        $this->postAs($this->admin(), $url, $this->variantForm(['sku' => '', 'options' => [(string) $size => (string) $medium]]))
            ->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->seeInDatabase('product_variants', ['product_id' => $this->productId, 'sku' => 'TRICKO-1-M']);

        // Without values the product SKU is taken, so the next free one
        $this->postAs($this->admin(), $url, $this->variantForm(['sku' => '', 'options' => []]))
            ->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->seeInDatabase('product_variants', ['product_id' => $this->productId, 'sku' => 'TRICKO-1-2']);
    }

    public function testCompareAtPriceMustBeHigherThanThePrice(): void
    {
        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['price' => '24,90', 'compare_at_price' => '24,90']));

        $result->assertOK();
        $result->assertSee(lang('Catalog.validation.comparePriceHigher'));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'compare_at_price_gross' => null]);
    }

    public function testAdminDeletesANonDefaultVariant(): void
    {
        $extra = (new ProductService())->addVariant($this->productId, ['sku' => 'TRICKO-XL', 'price_gross' => 2690]);

        $result = $this->postAs($this->admin(), 'admin/catalog/products/' . $this->productId . '/variants/' . $extra . '/delete', []);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->assertNotNull($this->grabFromDatabase('product_variants', 'deleted_at', ['id' => $extra]));
    }

    public function testTheDefaultVariantCannotBeDeleted(): void
    {
        (new ProductService())->addVariant($this->productId, ['sku' => 'TRICKO-XL', 'price_gross' => 2690]);

        $result = $this->postAs($this->admin(), $this->variantUrl() . '/delete', []);

        $result->assertRedirectTo(url_to('admin-catalog-variant-edit', $this->productId, $this->variantId));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'deleted_at' => null]);
    }

    public function testValueOfAnotherOptionIsRefused(): void
    {
        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť']]);
        $colour  = $options->createOption(['code' => 'colour'], [Locales::default() => ['name' => 'Farba']]);
        $red     = $options->createValue($colour, ['code' => 'red'], [Locales::default() => ['name' => 'Červená']]);

        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['options' => [(string) $size => (string) $red]]));

        $result->assertOK();
        $result->assertSee(lang('Catalog.admin.variants.optionMismatch'));
    }

    public function testAdminSetsQuantityPrices(): void
    {
        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['tiers' => [
            ['min' => '100', 'price' => '19,90'],
            ['min' => '10', 'price' => '22,90'],
            ['min' => '', 'price' => ''],
        ]]));

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->seeInDatabase('product_variant_price_tiers', ['variant_id' => $this->variantId, 'min_quantity' => 10, 'price_gross' => 2290]);
        $this->seeInDatabase('product_variant_price_tiers', ['variant_id' => $this->variantId, 'min_quantity' => 100, 'price_gross' => 1990]);
        $this->assertSame(2, $this->countRows('product_variant_price_tiers', ['variant_id' => $this->variantId]));

        $this->actingAs($this->admin())->get($this->variantUrl())->assertSee('22,90');

        // Clearing every row removes them
        $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['tiers' => [['min' => '', 'price' => '']]]))->assertRedirect();
        $this->assertSame(0, $this->countRows('product_variant_price_tiers', ['variant_id' => $this->variantId]));
    }

    public function testInvalidQuantityPricesAreRefused(): void
    {
        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['tiers' => [
            ['min' => '10', 'price' => '22,90'],
            ['min' => '10', 'price' => '21,90'],
        ]]));

        $result->assertOK();
        $result->assertSee(lang('Catalog.tiers.errors.duplicate', [10]));
        $this->assertSame(0, $this->countRows('product_variant_price_tiers', ['variant_id' => $this->variantId]));

        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['tiers' => [['min' => '1', 'price' => '22,90']]]));

        $result->assertOK();
        $result->assertSee(lang('Catalog.tiers.errors.min'));
    }

    public function testGtinIsCheckedAndSaved(): void
    {
        $result = $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['gtin' => '5996425916681']));

        $result->assertOK();
        $result->assertSee(lang('Catalog.validation.gtin'));

        $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['gtin' => '5996425916680']))->assertRedirect();
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'gtin' => '5996425916680']);
        $this->actingAs($this->admin())->get($this->variantUrl())->assertSeeInField('gtin', '5996425916680');

        $this->postAs($this->admin(), $this->variantUrl(), $this->variantForm(['gtin' => '']))->assertRedirect();
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'gtin' => null]);
    }

    private function variantUrl(): string
    {
        return 'admin/catalog/products/' . $this->productId . '/variants/' . $this->variantId;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function variantForm(array $overrides = []): array
    {
        return [
            'sku'              => 'TRICKO-1',
            'price'            => '24,90',
            'compare_at_price' => '29,90',
            'stock_on_hand'    => '4',
            'track_stock'      => '1',
            'allow_backorder'  => '0',
            'weight_g'         => '180',
            'position'         => '0',
            ...$overrides,
        ];
    }

    /**
     * @param array<string, mixed> $where
     */
    private function countRows(string $table, array $where): int
    {
        return $this->db->table($table)->where($where)->countAllResults();
    }
}
