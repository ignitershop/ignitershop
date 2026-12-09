<?php

declare(strict_types=1);

namespace Tests\Database\Catalog;

use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Catalog\Libraries\ProductSearchProvider;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;

/**
 * @internal
 */
final class ProductSearchProviderTest extends DatabaseTestCase
{
    protected $seed = TaxRatesSeeder::class;
    private ProductService $products;
    private int $taxClassId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->products   = new ProductService();
        $this->taxClassId = (int) $this->grabFromDatabase('tax_classes', 'id', ['code' => 'standard']);
    }

    public function testFindsByTheNameInTheDefaultLocale(): void
    {
        $mug = $this->product([Locales::default() => ['name' => 'Ceramic mug'], Locales::second() => ['name' => 'Stoneware mug']], 'MUG-1');

        $results = (new ProductSearchProvider())->search('ceram', 5);

        $this->assertSame([$mug], $this->ids($results));
        $this->assertSame('Ceramic mug', $results[0]->title);
        $this->assertStringContainsString('MUG-1', $results[0]->subtitle);
        $this->assertSame([], (new ProductSearchProvider())->search('Stoneware mug', 5));
    }

    public function testFindsBySkuOfAnyVariantWithAnExactSkuFirst(): void
    {
        $partial = $this->product([Locales::default() => ['name' => 'Stolička']], 'TABLE-10');
        $exact   = $this->product([Locales::default() => ['name' => 'Table']], 'TABLE-1');
        $other   = $this->product([Locales::default() => ['name' => 'Lamp']], 'SHELF-1');
        $this->products->addVariant($other, ['sku' => 'SHELF-TABLE', 'price_gross' => 100]);

        $results = (new ProductSearchProvider())->search('TABLE-1', 5);

        $this->assertSame([$exact, $partial], $this->ids($results));
        $this->assertSame([$other], $this->ids((new ProductSearchProvider())->search('shelf-table', 5)));
    }

    public function testDeletedVariantsAndProductsAreNotFound(): void
    {
        $product = $this->product([Locales::default() => ['name' => 'Bench']], 'BENCH-1');
        $gone    = $this->products->addVariant($product, ['sku' => 'BENCH-GONE', 'price_gross' => 100]);
        $this->products->deleteVariant($gone);

        $this->assertSame([], (new ProductSearchProvider())->search('BENCH-GONE', 5));

        $this->db->table('products')->where('id', $product)->update(['deleted_at' => date('Y-m-d H:i:s')]);

        $this->assertSame([], (new ProductSearchProvider())->search('Bench', 5));
    }

    /**
     * @param array<string, array<string, string>> $translations
     */
    private function product(array $translations, string $sku): int
    {
        return $this->products->create(
            ['tax_class_id' => $this->taxClassId, 'status' => 'active'],
            $translations,
            ['sku' => $sku, 'price_gross' => 1000],
        );
    }

    /**
     * @param list<AdminSearchResult> $results
     *
     * @return list<int>
     */
    private function ids(array $results): array
    {
        return array_map(static fn (AdminSearchResult $result): int => (int) basename($result->url), $results);
    }
}
