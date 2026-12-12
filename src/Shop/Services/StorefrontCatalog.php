<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Catalog\Contracts\MetaSuggesterInterface;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Shop\Data\SlugMatch;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Libraries\CatalogTexts;
use IgniterShop\Shop\Libraries\CategoryPaths;
use IgniterShop\Shop\Libraries\CategoryViewFactory;
use IgniterShop\Shop\Libraries\ProductCardFactory;
use IgniterShop\Shop\Libraries\ProductDetailBuilder;
use IgniterShop\Shop\Libraries\ProductListingQuery;
use IgniterShop\Shop\Libraries\ProductRatings;
use IgniterShop\Shop\Libraries\SlugResolver;
use IgniterShop\Shop\Libraries\StorefrontImages;
use IgniterShop\Shop\Libraries\StorefrontPrices;
use IgniterShop\Shop\Libraries\StorefrontSitemap;
use IgniterShop\Shop\Libraries\StorefrontVariants;
use IgniterShop\Shop\Libraries\VisibleCategoryTree;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\ProductCard;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\ProductView;

/**
 * Read side of the catalog for the storefront.
 *
 * Only what a customer may see comes out of here: active, not deleted
 * products, and categories that are active together with every category
 * above them. Texts are in the requested locale, falling back to the
 * default locale where a translation is missing.
 *
 * The entry point the storefront, the feeds and the sitemap use; the work
 * is done by the focused readers in Shop\Libraries, which share one
 * category tree per instance.
 *
 * @internal
 */
final readonly class StorefrontCatalog
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private VisibleCategoryTree $categories;
    private CategoryPaths $paths;
    private CatalogTexts $texts;
    private SlugResolver $slugs;
    private ProductListingQuery $listings;
    private ProductCardFactory $cards;
    private ProductDetailBuilder $details;
    private CategoryViewFactory $categoryViews;
    private StorefrontVariants $variants;
    private StorefrontSitemap $sitemap;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?PriceHistoryService $prices = null, ?BaseConnection $db = null, ?MetaSuggesterInterface $suggester = null)
    {
        $this->db = $db ?? Database::connect();
        $suggester ??= config(Seo::class)->makeSuggester();

        $this->categories    = new VisibleCategoryTree($this->db);
        $this->texts         = new CatalogTexts($this->db);
        $this->paths         = new CategoryPaths($this->categories, $this->texts->defaultLocale, $this->db);
        $this->slugs         = new SlugResolver($this->db, $this->texts->defaultLocale);
        $this->listings      = new ProductListingQuery($this->categories, $this->texts->defaultLocale, $this->db);
        $this->variants      = new StorefrontVariants($this->texts, $this->db);
        $images              = new StorefrontImages();
        $priceTags           = new StorefrontPrices($this->categories, $prices, $this->db);
        $ratings             = new ProductRatings();
        $this->cards         = new ProductCardFactory($this->texts, $this->variants, $images, $priceTags, $ratings, $this->db);
        $this->details       = new ProductDetailBuilder($this->texts, $this->variants, $images, $priceTags, $ratings, $suggester, $this->db);
        $this->categoryViews = new CategoryViewFactory($this->texts, $this->categories, $this->paths, $suggester, $this->db);
        $this->sitemap       = new StorefrontSitemap($this->texts, $this->categories, $this->paths, $this->db);
    }

    /**
     * Visible categories with at least one active product, in them or in a
     * category below them.
     *
     * @return list<int>
     */
    public function categoriesWithProducts(): array
    {
        return $this->categories->withProducts();
    }

    /**
     * The newest products for the home page, leaving out those that are
     * only in sections for businesses.
     *
     * @return list<ProductCard>
     */
    public function newestProducts(string $locale, int $limit): array
    {
        // The shop's own products: those only in sections for businesses
        // (promotional items, net prices) stay out of the home page
        return $this->cards->cards($this->listings->newest($this->categories->retailScope(), $limit), $locale);
    }

    /**
     * The categories of the shop's own products: every visible category
     * outside the sections for businesses, or null when there is no such
     * section (every product is the shop's own).
     *
     * @return list<int>|null
     */
    public function retailScope(): ?array
    {
        return $this->categories->retailScope();
    }

    /**
     * Every visible category.
     *
     * @return list<int>
     */
    public function visibleCategoryIds(): array
    {
        return array_keys($this->categories->all());
    }

    /**
     * One page of the products in any of the given categories.
     *
     * @param list<int> $categoryIds
     *
     * @return array{cards: list<ProductCard>, total: int}
     */
    public function productsInCategories(array $categoryIds, string $locale, ProductSort $sort, int $limit, int $offset): array
    {
        return $this->cardPage($this->listings->page($categoryIds, null, null, $sort, $locale, $limit, $offset), $locale);
    }

    /**
     * One page of the active products matching a text and facet filters,
     * optionally only in some categories: the database search, used when
     * the search engine is off or down (see ProductListingQuery::page()).
     *
     * @param list<int>|null $categoryIds
     * @param int|null       $featuredIn  the category whose recommended order applies (ProductSort::Recommended)
     *
     * @return array{cards: list<ProductCard>, total: int}
     */
    public function filteredProducts(?array $categoryIds, ProductFilters $filters, ?string $text, ProductSort $sort, string $locale, int $limit, int $offset, ?int $featuredIn = null): array
    {
        return $this->cardPage($this->listings->page($categoryIds, $filters, $text, $sort, $locale, $limit, $offset, $featuredIn), $locale);
    }

    /**
     * What a category listing can be filtered by, without counts.
     *
     * @param list<int> $categoryIds
     *
     * @return array{valueIds: list<int>, priceMin: int|null, priceMax: int|null}
     */
    public function listingFacets(array $categoryIds): array
    {
        return $this->listings->facets($categoryIds);
    }

    /**
     * Cards for products in the given order; ids that are not visible any
     * more are left out.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductCard>
     */
    public function cardsFor(array $productIds, string $locale): array
    {
        return $this->cards->visibleCards($productIds, $locale);
    }

    /**
     * Views of those of the given categories that are visible, in order.
     *
     * @param list<int> $categoryIds
     *
     * @return list<CategoryView>
     */
    public function visibleCategoryViews(array $categoryIds, string $locale): array
    {
        $visible = $this->categories->all();

        return $this->categoryViews->views(array_values(array_filter($categoryIds, static fn (int $id): bool => isset($visible[$id]))), $locale);
    }

    /**
     * Option values grouped by their option ("Size": S, M, L).
     *
     * @param list<int> $valueIds
     *
     * @return list<array{optionId: int, option: string, values: array<int, string>}>
     */
    public function optionValueGroups(array $valueIds, string $locale): array
    {
        return $this->variants->optionValueGroups($valueIds, $locale);
    }

    /**
     * The active product a slug points to, or null.
     */
    public function productBySlug(string $slug, string $locale): ?SlugMatch
    {
        $match = $this->slugs->resolve('product_translations', 'product_id', $slug, $locale);

        if (! $match instanceof SlugMatch) {
            return null;
        }

        $active = $this->db->table('products')
            ->where('id', $match->id)
            ->where('status', ProductStatus::Active->value)
            ->where('deleted_at')
            ->countAllResults() > 0;

        return $active ? $match : null;
    }

    /**
     * A product found by productBySlug(), with its variants.
     */
    public function product(int $productId, string $locale): ?ProductView
    {
        return $this->details->build($productId, $locale);
    }

    /**
     * The visible category a slug points to, or null.
     */
    public function categoryBySlug(string $slug, string $locale): ?SlugMatch
    {
        $match = $this->slugs->resolve('category_translations', 'category_id', $slug, $locale);

        return $match instanceof SlugMatch && $this->categories->isVisible($match->id) ? $match : null;
    }

    public function category(int $categoryId, string $locale): ?CategoryView
    {
        return $this->categoryViews->views([$categoryId], $locale)[0] ?? null;
    }

    /**
     * @return list<CategoryView>
     */
    public function topCategories(string $locale): array
    {
        return $this->childCategories(null, $locale);
    }

    /**
     * The header menu: the top categories, each with its visible
     * subcategories (one level).
     *
     * @return list<array{category: CategoryView, children: list<CategoryView>}>
     */
    public function navigation(string $locale): array
    {
        return array_map(
            fn (CategoryView $category): array => ['category' => $category, 'children' => $this->childCategories($category->id, $locale)],
            $this->topCategories($locale),
        );
    }

    /**
     * The visible categories from the top down to this one, for the
     * breadcrumbs; empty when it is not visible.
     *
     * @return list<CategoryView>
     */
    public function categoryTrail(int $categoryId, string $locale): array
    {
        return $this->categoryViews->views($this->categories->trailIds($categoryId), $locale);
    }

    /**
     * The ids of the visible categories from the top down to this one;
     * empty when it is not visible. Reads no more than the tree the
     * navigation has already loaded.
     *
     * @return list<int>
     */
    public function categoryTrailIds(int $categoryId): array
    {
        return $this->categories->trailIds($categoryId);
    }

    /**
     * The product's main category: the first of its categories that
     * customers can see. Null when none is visible.
     */
    public function primaryCategoryId(int $productId): ?int
    {
        return $this->categories->primaryOf($productId);
    }

    /**
     * The visible categories right below one, or the top level for null.
     *
     * @return list<CategoryView>
     */
    public function childCategories(?int $parentId, string $locale): array
    {
        return $this->categoryViews->views($this->categories->childIds($parentId), $locale);
    }

    /**
     * A visible category and every visible category below it.
     *
     * @return list<int>
     */
    public function categoryWithDescendants(int $categoryId): array
    {
        return $this->categories->withDescendants($categoryId);
    }

    /**
     * The product's own slug in each locale that has a translation.
     *
     * @return array<string, string> locale => slug
     */
    public function productSlugs(int $productId): array
    {
        return $this->texts->slugs('product_translations', 'product_id', $productId);
    }

    /**
     * The URL path of a visible category in a locale: its slug and those
     * of the categories above it, `home/kitchen`; null when it is not
     * visible. See CategoryUrl.
     */
    public function categoryPath(int $categoryId, string $locale): ?string
    {
        return $this->paths->path($categoryId, $locale);
    }

    /**
     * The path in every locale the category has a slug of its own in
     * (hreflang, the sitemap).
     *
     * @return array<string, string> locale => path
     */
    public function categoryPaths(int $categoryId): array
    {
        return $this->paths->pathsIn($categoryId, $this->categorySlugs($categoryId));
    }

    /**
     * @return array<string, string> locale => slug
     */
    public function categorySlugs(int $categoryId): array
    {
        return $this->texts->slugs('category_translations', 'category_id', $categoryId);
    }

    /**
     * Every product a customer can open, with its slug per locale and the
     * last change to it, its texts or its variants (Y-m-d H:i:s, or null).
     *
     * @return list<array{slugs: array<string, string>, updatedAt: string|null}>
     */
    public function sitemapProducts(): array
    {
        return $this->sitemap->products();
    }

    /**
     * Every visible category, in the same shape as sitemapProducts(); its
     * "slugs" are the paths of its URL in each locale.
     *
     * @return list<array{slugs: array<string, string>, updatedAt: string|null}>
     */
    public function sitemapCategories(): array
    {
        return $this->sitemap->categories();
    }

    /**
     * @param array{ids: list<int>, total: int} $page
     *
     * @return array{cards: list<ProductCard>, total: int}
     */
    private function cardPage(array $page, string $locale): array
    {
        return ['cards' => $this->cards->cards($page['ids'], $locale), 'total' => $page['total']];
    }
}
