<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class AdminStockTest extends AdminFeatureTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    public function testCustomerIsDenied(): void
    {
        $result = $this->actingAs($this->userInGroup('customer'))->get('admin/catalog/stock');

        $result->assertRedirect();
        $this->assertStringNotContainsString('/admin', $result->getRedirectUrl() ?? '');
    }

    public function testListsTrackedVariantsAndFiltersLowStock(): void
    {
        $this->variant('Stolička', 'CHAIR', 1);
        $this->variant('Bench', 'TABLE', 20);
        $this->variant('Poukaz', 'VOUCHER', 0, false);

        $result = $this->actingAs($this->admin())->get('admin/catalog/stock');

        $result->assertOK();
        $result->assertSee('CHAIR');
        $result->assertSee('TABLE');
        $result->assertDontSee('VOUCHER');

        $low = $this->actingAs($this->admin())->get('admin/catalog/stock?filter=low');

        $low->assertSee('CHAIR');
        $low->assertDontSee('TABLE');

        $search = $this->actingAs($this->admin())->get('admin/catalog/stock?q=Bench');

        $search->assertSee('TABLE');
        $search->assertDontSee('CHAIR');
    }

    public function testAddingStockRecordsAMovement(): void
    {
        $variantId = $this->variant('Stolička', 'CHAIR', 3);
        $admin     = $this->admin();

        $result = $this->postAs($admin, 'admin/catalog/stock/' . $variantId, ['context' => 'list', 'mode' => 'add', 'quantity' => '5', 'note' => 'Dodávka']);

        $result->assertRedirectTo(url_to('admin-catalog-stock'));
        $result->assertSessionHas('message', lang('Catalog.stock.adjusted', [8]));
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 8]);
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 5, 'stock_after' => 8, 'reason' => 'manual', 'note' => 'Dodávka', 'user_id' => $admin->id]);
    }

    public function testSettingStockOverHtmxReturnsTheRow(): void
    {
        $variantId = $this->variant('Stolička', 'CHAIR', 3);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/stock/' . $variantId, [
            'context' => 'list', 'mode' => 'set', 'quantity' => '10', 'reason' => 'correction',
        ]);

        $result->assertOK();
        $result->assertSee('CHAIR');
        $result->assertSee(lang('Catalog.stock.adjusted', [10]));
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 7, 'stock_after' => 10, 'reason' => 'correction']);
    }

    public function testInvalidInputChangesNothing(): void
    {
        $variantId = $this->variant('Stolička', 'CHAIR', 3);
        $before    = $this->movements($variantId);

        $result = $this->withHeaders(['HX-Request' => 'true'])->postAs($this->admin(), 'admin/catalog/stock/' . $variantId, [
            'context' => 'list', 'mode' => 'steal', 'quantity' => '-4', 'reason' => 'order',
        ]);

        $result->assertOK();
        $result->assertHeader('HX-Reswap', 'none');
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 3]);
        $this->assertSame($before, $this->movements($variantId));
    }

    public function testAnUntrackedVariantIsRefused(): void
    {
        $variantId = $this->variant('Poukaz', 'VOUCHER', 0, false);

        $result = $this->postAs($this->admin(), 'admin/catalog/stock/' . $variantId, ['mode' => 'add', 'quantity' => '2']);

        $result->assertRedirect();
        $result->assertSessionHas('error', lang('Catalog.stock.notTracked'));
        $this->assertSame(0, $this->movements($variantId));
    }

    private function variant(string $name, string $sku, int $stock, bool $tracked = true): int
    {
        (new ProductService())->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => $name]], ['sku' => $sku, 'price_gross' => 1000, 'track_stock' => $tracked ? 1 : 0, 'stock_on_hand' => $stock]);

        return (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => $sku]);
    }

    private function movements(int $variantId): int
    {
        return $this->db->table('stock_movements')->where('variant_id', $variantId)->countAllResults();
    }
}
