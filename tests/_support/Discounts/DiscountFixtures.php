<?php

declare(strict_types=1);

namespace Tests\Support\Discounts;

use CodeIgniter\I18n\Time;
use IgniterShop\Testing\Locales;

/**
 * Discount rows for tests; for classes extending DatabaseTestCase.
 */
trait DiscountFixtures
{
    /**
     * Inserts a discount (active, whole order, 10 % by default) with sk and
     * en names; returns its id.
     *
     * @param array<string, mixed> $row         discounts columns
     * @param list<int>            $productIds
     * @param list<int>            $categoryIds
     */
    protected function makeDiscount(array $row = [], array $productIds = [], array $categoryIds = [], string $name = 'Akcia'): int
    {
        $db  = db_connect();
        $now = Time::now()->toDateTimeString();

        $db->table('discounts')->insert(array_merge([
            'code'       => null,
            'type'       => 'percentage',
            'value'      => 1000,
            'scope'      => $productIds !== [] ? 'products' : ($categoryIds !== [] ? 'categories' : 'order'),
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $row));
        $id = (int) $db->insertID();

        $db->table('discount_translations')->insertBatch([
            ['discount_id' => $id, 'locale' => Locales::default(), 'name' => $name],
            ['discount_id' => $id, 'locale' => Locales::second(), 'name' => $name . ' EN'],
        ]);

        foreach ($productIds as $productId) {
            $db->table('discount_products')->insert(['discount_id' => $id, 'product_id' => $productId]);
        }

        foreach ($categoryIds as $categoryId) {
            $db->table('discount_categories')->insert(['discount_id' => $id, 'category_id' => $categoryId]);
        }

        return $id;
    }

    protected function productOf(int $variantId): int
    {
        return (int) db_connect()->table('product_variants')->select('product_id')->where('id', $variantId)->get()->getRow('product_id');
    }
}
