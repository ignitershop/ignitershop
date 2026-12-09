<?php

declare(strict_types=1);

namespace Tests\Database\Shop;

use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Services\OptionService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\ProductCard;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\ProductView;
use IgniterShop\Shop\ViewModels\VariantView;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Tax\TaxRatesSeeder;
use Tests\Support\Settings\VatModeFixtures;
use Tests\Support\Shop\StorefrontFixtures;

/**
 * The storefront's read side through its entry point, StorefrontCatalog,
 * with the readers in Shop\Libraries behind it.
 *
 * @internal
 */
final class StorefrontCatalogTest extends DatabaseTestCase
{
    use StorefrontFixtures;
    use VatModeFixtures;

    protected $seed = TaxRatesSeeder::class;

    protected function tearDown(): void
    {
        $this->forgetVatMode();

        parent::tearDown();
    }

    public function testACardIsPricedByItsCheapestVariant(): void
    {
        $productId = $this->product('TEE-1', 2490);
        (new ProductService())->addVariant($productId, ['sku' => 'TEE-2', 'price_gross' => 1990, 'track_stock' => 0]);
        $single = $this->product('MUG-1', 990);

        $cards = (new StorefrontCatalog())->cardsFor([$productId, $single], Locales::default());

        $this->assertContainsOnlyInstancesOf(ProductCard::class, $cards);
        $this->assertSame('Produkt TEE-1', $cards[0]->name);
        $this->assertSame(1990, $cards[0]->price->priceGross);
        $this->assertTrue($cards[0]->priceVaries);
        // Only a product with one variant can go to the cart from its card
        $this->assertNull($cards[0]->quickVariantId);
        $this->assertSame((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'MUG-1']), $cards[1]->quickVariantId);
        $this->assertFalse($cards[1]->priceVaries);
    }

    public function testCardsKeepTheOrderAndLeaveOutHiddenProducts(): void
    {
        $first = $this->product('A-1', 1000);
        $draft = $this->product('B-1', 1000, [], 'draft');
        $last  = $this->product('C-1', 1000);

        $cards = (new StorefrontCatalog())->cardsFor([$last, $draft, $first, 999999], Locales::default());

        $this->assertSame([$last, $first], array_map(static fn (ProductCard $card): int => $card->id, $cards));
        $this->assertSame([], (new StorefrontCatalog())->cardsFor([], Locales::default()));
    }

    public function testCardsTakeAFixedNumberOfQueries(): void
    {
        $category = $this->category('Tričká');
        $this->product('TEE-1', 1000, [$category]);
        $one = $this->listingQueries($category);

        foreach (range(2, 6) as $n) {
            $productId = $this->product('TEE-' . $n, 1000 + $n, [$category]);
            (new ProductService())->addVariant($productId, ['sku' => 'TEE-' . $n . 'B', 'price_gross' => 2000]);
        }

        $this->assertSame($one, $this->listingQueries($category));
    }

    public function testDiscountedCardsTakeAFixedNumberOfQueries(): void
    {
        $category = $this->category('Šály');
        $this->discountedProduct('SAL-1', [$category]);
        $one = $this->listingQueries($category);

        foreach (range(2, 6) as $n) {
            $this->discountedProduct('SAL-' . $n, [$category]);
        }

        $this->assertSame($one, $this->listingQueries($category));

        $cards = (new StorefrontCatalog())->filteredProducts([$category], new ProductFilters(), null, ProductSort::Newest, Locales::default(), 24, 0);

        $this->assertCount(6, $cards['cards']);

        foreach ($cards['cards'] as $card) {
            $this->assertSame(1500, $card->price->priceGross);
            $this->assertSame(2000, $card->price->compareAtGross);
            $this->assertSame(1800, $card->price->lowestPriorGross);
        }
    }

    public function testABusinessSectionShowsNetPricesForAVatPayer(): void
    {
        $this->sellerIsVatPayer();
        $business  = $this->category('Pre firmy', null, ['is_business' => 1]);
        $productId = $this->product('PEN-1', 123, [$business]);

        $catalog = new StorefrontCatalog();

        $this->assertTrue($catalog->cardsFor([$productId], Locales::default())[0]->price->showsNet());
        $this->assertTrue($catalog->category($business, Locales::default())?->business);

        $this->sellerIsVatPayer(false);
        $catalog = new StorefrontCatalog();

        $this->assertFalse($catalog->cardsFor([$productId], Locales::default())[0]->price->showsNet());
        $this->assertFalse($catalog->category($business, Locales::default())?->business);
    }

    public function testTheProductViewHasItsVariantsWithTheirOptions(): void
    {
        $options = new OptionService();
        $size    = $options->createOption(['code' => 'size'], [Locales::default() => ['name' => 'Veľkosť'], Locales::second() => ['name' => 'Size']]);
        $small   = $options->createValue($size, ['code' => 's'], [Locales::default() => ['name' => 'Malá'], Locales::second() => ['name' => 'Small']]);

        $productId = $this->product('TEE-1', 2490);
        $products  = new ProductService();
        $products->saveTranslation($productId, Locales::default(), ['name' => 'Tričko', 'safety_info' => 'Nie pre deti do 3 rokov.']);
        $products->saveTranslation($productId, Locales::second(), ['name' => 'T-shirt']);
        $products->setOptionValues((int) $this->grabFromDatabase('product_variants', 'id', ['sku' => 'TEE-1']), [$size => $small]);
        $products->addVariant($productId, ['sku' => 'TEE-2', 'price_gross' => 2990]);

        $product = (new StorefrontCatalog())->product($productId, Locales::second());

        $this->assertInstanceOf(ProductView::class, $product);
        $this->assertSame('T-shirt', $product->name);
        $this->assertSame(['Size: Small', 'TEE-2'], array_map(static fn (VariantView $variant): string => $variant->label, $product->variants));
        $this->assertSame([['option' => 'Size', 'value' => 'Small', 'swatch' => null]], $product->variants[0]->options);
        // Safety information never disappears in a translation
        $this->assertSame('Nie pre deti do 3 rokov.', $product->safetyInfo);
        // Without its own meta title, the suggester's
        $this->assertNotSame('', $product->metaTitle);
        $this->assertNull((new StorefrontCatalog())->product(999999, Locales::default()));
    }

    public function testSlugsResolvePerLocaleAndOnlyForVisibleRecords(): void
    {
        $productId = $this->product('BAG-1', 1590);
        $this->product('BAG-2', 1590, [], 'draft');
        $products = new ProductService();
        $products->saveTranslation($productId, Locales::second(), ['name' => 'Tote', 'slug' => 'tote']);
        $this->category('Skryté', null, ['is_active' => 0]);

        $catalog = new StorefrontCatalog();

        $this->assertSame($productId, $catalog->productBySlug('produkt-bag-1', Locales::default())?->id);
        // A Slovak link opened in English points to the English slug
        $match = $catalog->productBySlug('produkt-bag-1', Locales::second());
        $this->assertSame('tote', $match?->canonicalSlug);
        $this->assertNull($catalog->productBySlug('produkt-bag-2', Locales::default()));
        $this->assertNull($catalog->categoryBySlug('skryte', Locales::default()));
        $this->assertSame(self::sorted([Locales::second() => 'tote', Locales::default() => 'produkt-bag-1']), self::sorted($catalog->productSlugs($productId)));
    }

    public function testNavigationTrailAndPrimaryCategory(): void
    {
        $top   = $this->category('Doplnky');
        $child = $this->category('Čiapky', $top);
        $this->category('Skryté', $top, ['is_active' => 0]);
        $productId = $this->product('HAT-1', 1000, [$child]);

        $catalog    = new StorefrontCatalog();
        $navigation = $catalog->navigation(Locales::default());

        $this->assertCount(1, $navigation);
        $this->assertSame('Doplnky', $navigation[0]['category']->name);
        $this->assertSame(['Čiapky'], array_map(static fn (CategoryView $category): string => $category->name, $navigation[0]['children']));
        $this->assertSame(['Doplnky', 'Čiapky'], array_map(static fn (CategoryView $category): string => $category->name, $catalog->categoryTrail($child, Locales::default())));
        $this->assertSame($child, $catalog->primaryCategoryId($productId));
        $this->assertSame([$top, $child], $catalog->categoryWithDescendants($top));
        $this->assertSame([$top, $child], $catalog->categoriesWithProducts());
    }

    public function testTheSitemapListsVisibleProductsAndCategoriesWithProducts(): void
    {
        $category = $this->category('Doplnky');
        $this->category('Prázdna');
        $this->product('HAT-1', 1000, [$category]);
        $this->product('HAT-2', 1000, [$category], 'draft');

        $catalog = new StorefrontCatalog();

        $this->assertSame([[Locales::default() => 'produkt-hat-1']], array_map(static fn (array $entry): array => $entry['slugs'], $catalog->sitemapProducts()));
        $this->assertSame([[Locales::default() => 'doplnky']], array_map(static fn (array $entry): array => $entry['slugs'], $catalog->sitemapCategories()));
        $this->assertNotNull($catalog->sitemapProducts()[0]['updatedAt']);
    }

    /**
     * 20 € since March, 18 € for a week in May, back to 20 €, then
     * 15 € instead of 20 € from 1 June: Omnibus shows 18 €.
     *
     * @param list<int> $categoryIds
     */
    private function discountedProduct(string $sku, array $categoryIds): void
    {
        $products = new ProductService();

        Time::setTestNow('2026-03-01 08:00:00');
        $this->product($sku, 2000, $categoryIds);
        $variantId = (int) $this->grabFromDatabase('product_variants', 'id', ['sku' => $sku]);

        foreach (['2026-05-10 08:00:00' => 1800, '2026-05-17 08:00:00' => 2000, '2026-06-01 08:00:00' => 1500] as $moment => $price) {
            Time::setTestNow($moment);
            $products->changePrice($variantId, $price);
        }

        $this->db->table('product_variants')->where('id', $variantId)->update(['compare_at_price_gross' => 2000]);
        Time::setTestNow();
    }

    private function listingQueries(int $categoryId): int
    {
        return $this->countQueries(static function () use ($categoryId): void {
            (new StorefrontCatalog())->filteredProducts([$categoryId], new ProductFilters(), null, ProductSort::Newest, Locales::default(), 24, 0);
        });
    }

    /**
     * @param array<string, string> $slugs
     *
     * @return array<string, string>
     */
    private static function sorted(array $slugs): array
    {
        ksort($slugs);

        return $slugs;
    }
}
