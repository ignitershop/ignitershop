<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\Breadcrumbs;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\Pagination;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\SearchResults;

/**
 * Everything the category page shows around its listing: SEO meta,
 * breadcrumbs, the subcategory pills, and the sort, filter and paging
 * links.
 *
 * @internal
 */
final readonly class CategoryPageBuilder
{
    public function __construct(private StorefrontCatalog $catalog, private LocaleUrls $localeUrls)
    {
    }

    /**
     * A category URL from its path of slugs; the default sort, page 1 and no filters stay out of
     * the query.
     */
    public static function url(string $path, ProductSort $sort, int $page, ?ProductFilters $filters = null): string
    {
        $query = $filters?->toQuery() ?? [];

        if ($sort !== ProductSort::default()) {
            $query['sort'] = $sort->value;
        }

        if ($page > 1) {
            $query['page'] = $page;
        }

        return CategoryUrl::fromPath($path) . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * The data of the category views (IgniterShop\Shop\Views\Shop\category
     * and its htmx part _category_results).
     *
     * @return array<string, mixed>
     */
    public function data(CategoryView $category, SearchResults $listing, ProductFilters $filters, ProductSort $sort, Pagination $pagination, string $locale): array
    {
        $page     = $pagination->page;
        $sortUrls = [];

        foreach (ProductSort::cases() as $option) {
            $sortUrls[$option->value] = self::url($category->urlPath(), $option, 1, $filters);
        }

        $breadcrumbs = Breadcrumbs::to(
            lang('Shop.breadcrumbs.home'),
            url_to('home'),
            $this->catalog->categoryTrail($category->id, $locale),
        );

        return [
            // The canonical URL keeps the page but not the sort order or
            // the filters: a sorted or filtered list is the same content.
            'meta' => new PageMeta(
                $category->metaTitle,
                $category->metaDescription,
                self::url($category->urlPath(), ProductSort::default(), $page),
                // Only the first page has a counterpart worth linking.
                $page === 1 ? $this->localeUrls->alternates('shop-category', array_map(static fn (string $path): array => [$path], $this->catalog->categoryPaths($category->id))) : [],
                jsonLd: [$breadcrumbs->jsonLd()],
                image: $category->image,
                // A category without any product yet is no page to find
                noindex: $listing->total === 0 && $filters->isEmpty(),
                socialTitle: $category->name,
            ),
            'breadcrumbs' => $breadcrumbs,
            // The header marks the sections above it
            'menuCategoryId' => $category->id,
            'category'       => $category,
            'pills'          => $this->pills($category, $locale),
            'listing'        => $listing,
            'filters'        => $filters,
            'pagination'     => $pagination,
            'sort'           => $sort,
            'sortUrls'       => $sortUrls,
            'clearUrl'       => self::url($category->urlPath(), $sort, 1),
            'previousUrl'    => $pagination->hasPrevious() ? self::url($category->urlPath(), $sort, $page - 1, $filters) : null,
            'nextUrl'        => $pagination->hasNext() ? self::url($category->urlPath(), $sort, $page + 1, $filters) : null,
        ];
    }

    /**
     * Pills above the products: "All" and the subcategories; in a category
     * without subcategories its siblings, with "All" leading to the parent.
     * Empty when there is nothing to switch to.
     *
     * @return list<array{label: string, url: string, current: bool}>
     */
    private function pills(CategoryView $category, string $locale): array
    {
        $children = $this->catalog->childCategories($category->id, $locale);
        $parent   = $category;

        if ($children === []) {
            $trail  = $this->catalog->categoryTrail($category->id, $locale);
            $parent = $trail[count($trail) - 2] ?? null;

            if ($parent === null) {
                return [];
            }

            $children = $this->catalog->childCategories($parent->id, $locale);
        }

        if (count($children) < ($parent === $category ? 1 : 2)) {
            return [];
        }

        $pills = [['label' => lang('Shop.category.all'), 'url' => CategoryUrl::for($parent), 'current' => $parent === $category]];

        foreach ($children as $child) {
            $pills[] = ['label' => $child->name, 'url' => CategoryUrl::for($child), 'current' => $child->id === $category->id];
        }

        return $pills;
    }
}
