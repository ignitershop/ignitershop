<?php

declare(strict_types=1);

namespace Tests\Support\Shop;

use CodeIgniter\Events\Events;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\Locales;

/**
 * Categories and products for the tests of the storefront's readers, and
 * a query counter. For a DatabaseTestCase seeded with TaxRatesSeeder.
 */
trait StorefrontFixtures
{
    /**
     * @param array{position?: int, is_active?: bool|int, is_business?: bool|int} $data
     */
    private function category(string $name, ?int $parentId = null, array $data = []): int
    {
        return (new CategoryService())->create(['parent_id' => $parentId] + $data, [Locales::default() => ['name' => $name]]);
    }

    /**
     * A product, active by default, with one variant (stock tracked, 5 on hand), named
     * "Produkt <sku>" in Slovak.
     *
     * @param list<int>            $categoryIds
     * @param array<string, mixed> $variant     extra variant columns
     */
    private function product(string $sku, int $price, array $categoryIds = [], string $status = 'active', array $variant = []): int
    {
        $products  = new ProductService();
        $productId = $products->create(
            ['tax_class_id' => (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']), 'status' => $status],
            [Locales::default() => ['name' => 'Produkt ' . $sku]],
            $variant + ['sku' => $sku, 'price_gross' => $price, 'track_stock' => 1, 'stock_on_hand' => 5],
        );

        if ($categoryIds !== []) {
            $products->setCategories($productId, $categoryIds);
        }

        return $productId;
    }

    /**
     * How many database queries the callback runs.
     *
     * @param callable(): mixed $callback
     */
    private function countQueries(callable $callback): int
    {
        $count    = 0;
        $listener = static function () use (&$count): void {
            $count++;
        };

        Events::on('DBQuery', $listener);

        try {
            $callback();
        } finally {
            Events::removeListener('DBQuery', $listener);
        }

        return $count;
    }
}
