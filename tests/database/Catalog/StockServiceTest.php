<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\Events\Events;
use IgniterShop\Catalog\Entities\StockMovement;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\InsufficientStockException;
use IgniterShop\Catalog\Libraries\StockReference;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\CatalogImporter;
use IgniterShop\Catalog\Services\ProductCsvImport;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use IgniterShop\Users\Models\UserModel;
use InvalidArgumentException;

/**
 * @internal
 */
final class StockServiceTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private StockService $stock;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stock      = new StockService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    public function testAdjustChangesTheStockAndRecordsAMovement(): void
    {
        $variantId = $this->variant('TEE', 5);
        $userId    = $this->userId();

        $after = $this->stock->adjust($variantId, 3, StockReason::Manual, null, 'Delivery', $userId);

        $this->assertSame(8, $after);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 8]);
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 3, 'stock_after' => 8, 'reason' => 'manual', 'note' => 'Delivery', 'user_id' => $userId]);

        $this->assertSame(6, $this->stock->adjust($variantId, -2, StockReason::Correction, new StockReference('stocktake', 7, 'Q1')));
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => -2, 'stock_after' => 6, 'reason' => 'correction', 'reference_type' => 'stocktake', 'reference_id' => 7, 'reference_label' => 'Q1', 'user_id' => null]);
    }

    public function testSetRecordsTheDifferenceAndNothingWhenUnchanged(): void
    {
        $variantId = $this->variant('TEE', 5);
        $before    = $this->movements($variantId);

        $this->assertSame(12, $this->stock->set($variantId, 12, StockReason::Correction));
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 7, 'stock_after' => 12, 'reason' => 'correction']);

        $this->stock->set($variantId, 12, StockReason::Correction);
        $this->stock->adjust($variantId, 0, StockReason::Manual);

        $this->assertSame($before + 1, $this->movements($variantId));
    }

    public function testAGuardedAdjustNeverGoesBelowTheFloor(): void
    {
        $variantId = $this->variant('TEE', 2);
        $before    = $this->movements($variantId);

        try {
            $this->stock->adjust($variantId, -3, StockReason::Order, floor: 0);
            $this->fail('The stock went below zero.');
        } catch (InsufficientStockException $e) {
            $this->assertSame($variantId, $e->variantId);
        }

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 2]);
        $this->assertSame($before, $this->movements($variantId));

        // The last two pieces may go; without a floor (a backorder) more may
        $this->assertSame(0, $this->stock->adjust($variantId, -2, StockReason::Order, floor: 0));
        $this->assertSame(-1, $this->stock->adjust($variantId, -1, StockReason::Order));
    }

    public function testRefusesAnUnknownVariant(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->stock->adjust(999999, 1, StockReason::Manual);
    }

    public function testFiresTheStockChangedEvent(): void
    {
        $variantId = $this->variant('TEE', 1);
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $variantId]);
        $seen      = [];
        $listener  = static function (?StockMovement $movement = null, int $product = 0) use (&$seen): void {
            if (! $movement instanceof StockMovement) {
                return;
            }

            $seen[] = [$movement->change, $movement->stock_after, $movement->reason, $product];
        };
        Events::on('catalog.stockChanged', $listener);

        try {
            $this->stock->adjust($variantId, 4, StockReason::Manual);
        } finally {
            Events::removeListener('catalog.stockChanged', $listener);
        }

        $this->assertSame([[4, 5, 'manual', $productId]], $seen);
    }

    public function testTheStartingStockOfANewVariantIsAMovement(): void
    {
        $userId    = $this->userId();
        $productId = (new ProductService())->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Šál']], ['sku' => 'SAL', 'price_gross' => 1500, 'stock_on_hand' => 4], StockReason::Manual, $userId);
        $variantId = (new ProductService())->addVariant($productId, ['sku' => 'SAL-2', 'price_gross' => 1500]);

        $this->seeInDatabase('stock_movements', ['variant_id' => (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SAL']), 'change' => 4, 'stock_after' => 4, 'reason' => 'manual', 'user_id' => $userId]);
        // Nothing to record for a variant starting at zero
        $this->assertSame(0, $this->movements($variantId));
    }

    public function testTheModelCannotChangeTheStock(): void
    {
        $variantId = $this->variant('TEE', 5);

        model(ProductVariantModel::class, false)->update($variantId, ['stock_on_hand' => 50, 'weight_g' => 100]);

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 5, 'weight_g' => 100]);
    }

    public function testCatalogImportRecordsImportMovementsAndReadsAvailability(): void
    {
        $importer = new CatalogImporter();
        $stats    = $importer->import(['products' => [
            ['sku' => 'MUG', 'name' => [Locales::default() => 'Hrnček'], 'price' => '9,90', 'stock' => 6],
            ['sku'         => 'BAG', 'name' => [Locales::default() => 'Taška'], 'price' => '19', 'availability' => 'made_to_order', 'lead_time_days' => 10,
                'variants' => [['sku' => 'BAG-S'], ['sku' => 'BAG-L', 'lead_time_days' => 14]]],
            ['sku' => 'BAD', 'name' => [Locales::default() => 'Zlé'], 'price' => '1', 'availability' => 'sometimes'],
        ]]);

        $this->assertSame(2, $stats['created']);
        $this->assertSame(1, $stats['failed']);
        $this->seeInDatabase('stock_movements', ['variant_id' => (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'MUG']), 'change' => 6, 'reason' => 'import']);
        $this->seeInDatabase('product_variants', ['sku' => 'BAG-S', 'availability' => 'made_to_order', 'lead_time_days' => 10]);
        $this->seeInDatabase('product_variants', ['sku' => 'BAG-L', 'availability' => 'made_to_order', 'lead_time_days' => 14]);

        // Run again: the availability follows the file, the stock is left alone
        $importer->import(['products' => [
            ['sku' => 'MUG', 'name' => [Locales::default() => 'Hrnček'], 'price' => '9,90', 'stock' => 99, 'availability' => 'made_to_order', 'lead_time_days' => 3],
        ]]);
        $this->seeInDatabase('product_variants', ['sku' => 'MUG', 'stock_on_hand' => 6, 'availability' => 'made_to_order', 'lead_time_days' => 3]);
    }

    public function testCsvImportRecordsCsvMovements(): void
    {
        $variantId = $this->variant('TEE', 3);
        $userId    = $this->userId();

        (new ProductCsvImport())->apply("sku;stock\nTEE;8\n", $userId);

        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 8]);
        $this->seeInDatabase('stock_movements', ['variant_id' => $variantId, 'change' => 5, 'stock_after' => 8, 'reason' => 'csv', 'user_id' => $userId]);
    }

    private function variant(string $sku, int $stock): int
    {
        (new ProductService())->create(['tax_class_id' => $this->taxClassId], [Locales::default() => ['name' => 'Produkt ' . $sku]], ['sku' => $sku, 'price_gross' => 1000, 'track_stock' => 1, 'stock_on_hand' => $stock]);

        return (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => $sku]);
    }

    private function movements(int $variantId): int
    {
        return $this->db->table('stock_movements')->where('variant_id', $variantId)->countAllResults();
    }

    private function userId(): int
    {
        return (int) fake(UserModel::class)->id;
    }
}
