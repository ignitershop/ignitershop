<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Entities\PriceHistoryEntry;
use IgniterShop\Catalog\Models\PriceHistoryModel;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * Omnibus over real price_history rows written by price changes.
 *
 * @internal
 */
final class PriceHistoryServiceTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private PriceHistoryService $history;
    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products = new ProductService();
        $this->history  = new PriceHistoryService();

        // 20 € since March, 18 € for a week in May, back to 20 €, then a
        // discount to 15 € on 1 June.
        Time::setTestNow('2026-03-01 08:00:00');
        $this->products->create(
            ['tax_class_id' => (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard'])],
            [Locales::default() => ['name' => 'Šál']],
            ['sku' => 'SAL-1', 'price_gross' => 2000],
        );
        $this->variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'SAL-1']);

        $this->changePriceAt('2026-05-10 08:00:00', 1800);
        $this->changePriceAt('2026-05-17 08:00:00', 2000);
        $this->changePriceAt('2026-06-01 08:00:00', 1500);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testLowestPriceInTheThirtyDaysBeforeTheDiscount(): void
    {
        $this->assertSame(1800, $this->history->lowestPriceBefore($this->variantId, Time::parse('2026-06-01 08:00:00')));
    }

    public function testLowestPriceBeforeCurrentUsesWhenTheCurrentPriceStarted(): void
    {
        $this->assertSame(1800, $this->history->lowestPriceBeforeCurrent($this->variantId));
    }

    public function testCheaperWeekOutsideTheWindowDoesNotCount(): void
    {
        // On 20 June the window opens on 21 May, after the 18 € week ended.
        $this->assertSame(1500, $this->history->lowestPriceBefore($this->variantId, Time::parse('2026-06-20 08:00:00')));
        // A 10-day window before the discount opens on 22 May, after it too.
        $this->assertSame(2000, $this->history->lowestPriceBefore($this->variantId, Time::parse('2026-06-01 08:00:00'), 10));
    }

    public function testPriceInForceAtWindowStartCounts(): void
    {
        // Window 2026-05-12 .. 2026-06-11: the 18 € price started before it
        // but was still in force when it opened.
        $this->assertSame(1500, $this->history->lowestPriceBefore($this->variantId, Time::parse('2026-06-11 08:00:00')));
        $this->assertSame(1800, $this->history->lowestPriceBefore($this->variantId, Time::parse('2026-06-01 08:00:00'), 20));
    }

    public function testNoPriceBeforeTheVariantExisted(): void
    {
        $this->assertNull($this->history->lowestPriceBefore($this->variantId, Time::parse('2026-02-01 00:00:00')));
    }

    public function testUnknownVariant(): void
    {
        $this->assertNull($this->history->lowestPriceBeforeCurrent(999_999));
    }

    public function testTheBatchedLookupMatchesTheSingleOne(): void
    {
        $histories = [
            // Only the current price: nothing before it
            'NEW' => [['2026-06-01 08:00:00', 1500]],
            // Exactly 30 days before: in force when the window opens
            'EDGE' => [['2026-05-02 08:00:00', 1000], ['2026-06-01 08:00:00', 1500]],
            // A second after the window opened, the older price still counts
            'INSIDE' => [['2026-04-01 08:00:00', 3000], ['2026-05-02 08:00:01', 2500], ['2026-06-01 08:00:00', 2000]],
            // Older than the window and replaced before it opened
            'STALE' => [['2026-03-01 08:00:00', 500], ['2026-04-01 08:00:00', 2500], ['2026-06-01 08:00:00', 2000]],
            // Two prices from the same moment: the later row wins
            'TIE' => [['2026-04-01 08:00:00', 700], ['2026-04-01 08:00:00', 2700], ['2026-06-01 08:00:00', 2000]],
            // A row from the same moment as the current one is the reduction itself
            'SAME' => [['2026-04-01 08:00:00', 2500], ['2026-06-01 08:00:00', 900], ['2026-06-01 08:00:00', 2000]],
            // The window crosses the end of summer time
            'DST' => [['2026-10-11 08:00:00', 1200], ['2026-10-30 08:00:00', 1300], ['2026-11-10 08:00:00', 1100]],
        ];
        $expected   = ['SETUP' => 1800, 'NEW' => null, 'EDGE' => 1000, 'INSIDE' => 2500, 'STALE' => 2500, 'TIE' => 2700, 'SAME' => 2500, 'DST' => 1200];
        $variantIds = ['SETUP' => $this->variantId];

        foreach ($histories as $sku => $entries) {
            $variantIds[$sku] = $this->variantWithHistory($sku, $entries);
        }

        $batched = $this->history->lowestPricesBeforeCurrent([...array_values($variantIds), 999_999]);

        foreach ($variantIds as $sku => $variantId) {
            $current = model(PriceHistoryModel::class, false)->latestFor($variantId);
            $this->assertInstanceOf(PriceHistoryEntry::class, $current);
            $this->assertSame($expected[$sku], $this->history->lowestPriceBefore($variantId, $current->valid_from), $sku);
            $this->assertSame($expected[$sku], $batched[$variantId] ?? null, $sku);
            $this->assertSame($expected[$sku], $this->history->lowestPriceBeforeCurrent($variantId), $sku);
        }

        $this->assertArrayNotHasKey(999_999, $batched);
        $this->assertSame([], $this->history->lowestPricesBeforeCurrent([]));
    }

    /**
     * A variant whose price history is exactly these rows, in this order.
     *
     * @param list<array{0: string, 1: int}> $entries valid_from, price_gross
     */
    private function variantWithHistory(string $sku, array $entries): int
    {
        $productId = (int) $this->grabFromDatabase('product_variants', 'product_id', ['id' => $this->variantId]);
        $variantId = $this->products->addVariant($productId, ['sku' => $sku, 'price_gross' => $entries[array_key_last($entries)][1]]);

        $this->db->table('price_history')->where('variant_id', $variantId)->delete();

        foreach ($entries as [$validFrom, $price]) {
            $this->db->table('price_history')->insert(['variant_id' => $variantId, 'price_gross' => $price, 'valid_from' => $validFrom]);
        }

        return $variantId;
    }

    private function changePriceAt(string $moment, int $price): void
    {
        Time::setTestNow($moment);
        $this->products->changePrice($this->variantId, $price);
    }
}
