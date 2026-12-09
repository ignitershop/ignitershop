<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * The "Price and stock" card of a product's Details tab.
 *
 * @internal
 */
final class AdminProductPriceCardTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $productId;
    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        Time::setTestNow('2026-03-01 08:00:00');
        $taxClassId      = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
        $this->productId = (new ProductService())->create(['tax_class_id' => $taxClassId], [Locales::default() => ['name' => 'Tričko']], ['sku' => 'TRICKO-1', 'price_gross' => 2490, 'stock_on_hand' => 3]);
        $this->variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TRICKO-1']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testSingleVariantProductShowsTheCard(): void
    {
        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId);

        $result->assertOK();
        $result->assertSee('id="product-price-card"');
        $result->assertSee('id="product-price-form"');
        $result->assertSee('id="product-stock-form"');
        $result->assertSeeInField('price', '24,90');
        $result->assertSee(lang('Catalog.admin.products.editVariant'));
    }

    public function testPriceUpdateOverHtmxSwapsTheCardAndRecordsHistory(): void
    {
        Time::setTestNow('2026-03-15 12:00:00');

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), $this->priceUrl(), ['price' => '19,90', 'compare_at_price' => '29,90']);

        $result->assertOK();
        $result->assertSee('id="product-price-card"');
        $result->assertSee(lang('Catalog.admin.products.priceSaved'));
        $result->assertDontSee('id="details"');
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 1990, 'compare_at_price_gross' => 2990]);
        $this->seeInDatabase('price_history', ['variant_id' => $this->variantId, 'price_gross' => 1990, 'valid_from' => '2026-03-15 12:00:00']);
    }

    public function testPriceUpdateWithoutJavaScriptRedirectsBack(): void
    {
        $result = $this->postAs($this->admin(), $this->priceUrl(), ['price' => '21.50', 'compare_at_price' => '']);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $result->assertSessionHas('message', lang('Catalog.admin.products.priceSaved'));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 2150, 'compare_at_price_gross' => null]);
        $this->assertSame(2, $this->countRows('price_history', ['variant_id' => $this->variantId]));
    }

    public function testInvalidPriceKeepsTheCardOpenWithTheError(): void
    {
        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), $this->priceUrl(), ['price' => '20,00', 'compare_at_price' => '10,00']);

        $result->assertOK();
        $result->assertSee('is-invalid');
        $result->assertSeeInField('compare_at_price', '10,00');
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 2490, 'compare_at_price_gross' => null]);
        $this->assertSame(1, $this->countRows('price_history', ['variant_id' => $this->variantId]));
    }

    public function testStockAdjustFromTheCardLogsAMovement(): void
    {
        $admin = $this->admin();

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($admin, 'admin/catalog/stock/' . $this->variantId, ['context' => 'product', 'mode' => 'add', 'quantity' => '5']);

        $result->assertOK();
        $result->assertSee('id="product-price-card"');
        $result->assertSee(lang('Catalog.stock.adjusted', [8]));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'stock_on_hand' => 8]);
        $this->seeInDatabase('stock_movements', ['variant_id' => $this->variantId, 'change' => 5, 'stock_after' => 8, 'reason' => 'manual', 'user_id' => $admin->id]);
    }

    public function testStockAdjustFromTheCardWithoutJavaScriptRedirectsToTheProduct(): void
    {
        $result = $this->postAs($this->admin(), 'admin/catalog/stock/' . $this->variantId, ['context' => 'product', 'mode' => 'set', 'quantity' => '10']);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $this->seeInDatabase('stock_movements', ['variant_id' => $this->variantId, 'change' => 7, 'stock_after' => 10]);
    }

    public function testMultiVariantProductShowsASummary(): void
    {
        (new ProductService())->addVariant($this->productId, ['sku' => 'TRICKO-2', 'price_gross' => 2990, 'stock_on_hand' => 4]);

        $result = $this->actingAs($this->admin())->get('admin/catalog/products/' . $this->productId);

        $result->assertOK();
        $result->assertSee('id="product-price-card"');
        $result->assertDontSee('id="product-price-form"');
        $result->assertSee(lang('Catalog.admin.products.manageVariants', [2]));
        $result->assertSee(lang('Catalog.admin.products.totalStock'));
        $result->assertSee('data-total-stock>7<');
    }

    public function testPriceOfAMultiVariantProductIsRefused(): void
    {
        (new ProductService())->addVariant($this->productId, ['sku' => 'TRICKO-2', 'price_gross' => 2990]);

        $result = $this->postAs($this->admin(), $this->priceUrl(), ['price' => '1,00']);

        $result->assertRedirectTo(url_to('admin-catalog-product-edit', $this->productId));
        $result->assertSessionHas('error', lang('Catalog.admin.productTools.quickNotEditable'));
        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 2490]);
    }

    public function testCatalogPermissionIsRequired(): void
    {
        $user = $this->userInGroup('customer');
        $user->addPermission('admin.access');

        $this->postAs($user, $this->priceUrl(), ['price' => '1,00'])->assertRedirect();

        $this->seeInDatabase('product_variants', ['id' => $this->variantId, 'price_gross' => 2490]);
        $this->assertSame(1, $this->countRows('price_history', ['variant_id' => $this->variantId]));
    }

    private function priceUrl(): string
    {
        return 'admin/catalog/products/' . $this->productId . '/price';
    }

    /**
     * @param array<string, int|string> $where
     */
    private function countRows(string $table, array $where): int
    {
        return $this->db->table($table)->where($where)->countAllResults();
    }
}
