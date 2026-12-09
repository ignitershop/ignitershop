<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Shop\Libraries\StorefrontProductSummaries;
use IgniterShop\Shop\ViewModels\ProductSummary;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Wishlist\Config\Wishlist as WishlistConfig;

/**
 * The storefront's products as the cart and the wishlist read them
 * (ProductSummaryProviderInterface).
 *
 * @internal
 */
final class StorefrontProductSummariesTest extends DatabaseTestCase
{
    use CartFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    public function testItIsTheCartsAndTheWishlistsProvider(): void
    {
        $this->assertSame(StorefrontProductSummaries::class, config(CartConfig::class)->productSummaryProvider);
        $this->assertSame(StorefrontProductSummaries::class, config(WishlistConfig::class)->productSummaryProvider);
    }

    public function testVisibleProductsInTheGivenOrder(): void
    {
        $first  = $this->productOf($this->makeVariant('SUM-1', 1990));
        $second = $this->productOf($this->makeVariant('SUM-2', 2490));
        $draft  = $this->productOf($this->makeVariant('SUM-3', 990, [], 'standard', 'draft'));

        $summaries = (new StorefrontProductSummaries())->summaries([$second, $draft, $first], Locales::second());

        $this->assertContainsOnlyInstancesOf(ProductSummary::class, $summaries);
        $this->assertSame([$second, $first], array_map(static fn (ProductSummary $summary): int => $summary->id, $summaries));
        $this->assertSame('Product SUM-2', $summaries[0]->name);
        $this->assertSame('product-sum-2', $summaries[0]->slug);
        $this->assertSame(2490, $summaries[0]->price);
        $this->assertFalse($summaries[0]->priceVaries);
        $this->assertNull($summaries[0]->image);
    }

    public function testNoIdsNoQuery(): void
    {
        $this->assertSame([], (new StorefrontProductSummaries())->summaries([], Locales::default()));
    }

    private function productOf(int $variantId): int
    {
        return (int) model(ProductVariantModel::class, false)->find($variantId)?->product_id;
    }
}
