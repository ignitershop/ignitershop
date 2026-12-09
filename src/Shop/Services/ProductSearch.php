<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Search\Contracts\SearchEngineInterface;
use IgniterShop\Search\Data\SearchFilter;
use IgniterShop\Search\Data\SearchQuery;
use IgniterShop\Search\Data\SearchResponse;
use IgniterShop\Search\Libraries\Highlight;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Enums\SearchSort;
use IgniterShop\Shop\ViewModels\FacetGroup;
use IgniterShop\Shop\ViewModels\FacetOption;
use IgniterShop\Shop\ViewModels\Facets;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\ProductCard;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\SearchHit;
use IgniterShop\Shop\ViewModels\SearchResults;

/**
 * Storefront product search and listing facets.
 *
 * Out of the box the search runs on the database (StorefrontCatalog):
 * names, short descriptions and SKUs, no relevance and no facet counts.
 *
 * With a search engine enabled (`Config\Search::$engine`, set by a search
 * engine add-on), the engine finds and ranks the products, with typo
 * tolerance, highlights and facet counts. The cards themselves always come
 * from the database, so prices, discounts and stock are never stale and a
 * product hidden since the last reindex never shows. When the engine fails
 * (it logs it and stays away for a while), the search runs on the
 * database again: the shop never breaks because the engine is down.
 *
 * @internal
 */
final readonly class ProductSearch
{
    /**
     * Words of the short description around the match in a result.
     */
    private const int SNIPPET_WORDS = 20;

    private StorefrontCatalog $catalog;
    private SearchEngineInterface $engine;

    public function __construct(?StorefrontCatalog $catalog = null, ?SearchEngineInterface $engine = null)
    {
        $this->catalog = $catalog ?? new StorefrontCatalog();
        $this->engine  = $engine ?? service('search');
    }

    public function minQueryLength(): int
    {
        return max(1, $this->engine->config()->minQueryLength);
    }

    /**
     * One page of the products matching a query.
     */
    public function search(string $query, ProductFilters $filters, SearchSort $sort, string $locale, int $perPage, int $page): SearchResults
    {
        $result = $this->engine->search(ProductIndexer::UID, new SearchQuery(
            text: $query,
            filters: $this->filters($locale, null, $filters),
            facets: ['category_ids', 'option_value_ids', 'price_min'],
            sort: $this->sortBy($sort),
            page: $page,
            perPage: $perPage,
            retrieve: ['product_id', 'name', 'short_description'],
            highlight: ['name', 'short_description'],
            crop: ['short_description'],
            cropWords: self::SNIPPET_WORDS,
        ));

        if (! $result instanceof SearchResponse) {
            return $this->databaseSearch($query, $sort, $locale, $perPage, $page);
        }

        return new SearchResults(
            $this->hits($result, $locale),
            $result->total,
            $this->facets($result, $filters, $locale, true),
            true,
        );
    }

    /**
     * The first few matches, for the live results under the search field.
     *
     * @return list<SearchHit>
     */
    public function suggest(string $query, string $locale, int $limit): array
    {
        return $this->search($query, new ProductFilters(), SearchSort::Relevance, $locale, $limit, 1)->hits;
    }

    /**
     * One page of a category and everything below it, filtered. The list
     * itself comes from the database, exact and current; a search engine,
     * when one is available, adds how many products each filter value
     * would show.
     *
     * @param list<int> $categoryIds the category and its descendants
     */
    public function categoryListing(int $categoryId, array $categoryIds, ProductFilters $filters, ProductSort $sort, string $locale, int $perPage, int $page): SearchResults
    {
        $listing = $this->catalog->filteredProducts($categoryIds, $filters, null, $sort, $locale, $perPage, ($page - 1) * $perPage, $categoryId);
        $hits    = array_map(self::plainHit(...), $listing['cards']);

        $result = $this->engine->search(ProductIndexer::UID, new SearchQuery(
            filters: $this->filters($locale, $categoryId, $filters),
            facets: ['option_value_ids', 'price_min'],
            perPage: 0,
        ));

        if ($result instanceof SearchResponse) {
            return new SearchResults($hits, $listing['total'], $this->facets($result, $filters, $locale, false), true);
        }

        $available = $this->catalog->listingFacets($categoryIds);

        return new SearchResults(
            $hits,
            $listing['total'],
            new Facets(
                $this->valueGroups(array_fill_keys($available['valueIds'], null), $filters, $locale, false),
                $available['priceMin'],
                $available['priceMax'],
            ),
            false,
        );
    }

    /**
     * One page of all the shop's own products, filtered: the search page
     * without a query. Products only in sections for businesses stay out,
     * as on the home page. The list comes from the database; a search
     * engine, when one is available, adds the facet counts.
     */
    public function allProducts(ProductFilters $filters, SearchSort $sort, string $locale, int $perPage, int $page): SearchResults
    {
        $scope   = $this->catalog->retailScope();
        $listing = $this->catalog->filteredProducts($scope, $filters, null, $sort->listingSort(), $locale, $perPage, ($page - 1) * $perPage);
        $hits    = array_map(self::plainHit(...), $listing['cards']);

        $filter = $this->filters($locale, null, $filters);

        if ($scope !== null) {
            $filter[] = SearchFilter::in('category_ids', $scope);
        }

        $result = $this->engine->search(ProductIndexer::UID, new SearchQuery(
            filters: $filter,
            facets: ['category_ids', 'option_value_ids', 'price_min'],
            perPage: 0,
        ));

        if ($result instanceof SearchResponse) {
            return new SearchResults($hits, $listing['total'], $this->facets($result, $filters, $locale, true), true);
        }

        $available = $this->catalog->listingFacets($scope ?? $this->catalog->visibleCategoryIds());

        return new SearchResults(
            $hits,
            $listing['total'],
            new Facets(
                $this->valueGroups(array_fill_keys($available['valueIds'], null), $filters, $locale, false),
                $available['priceMin'],
                $available['priceMax'],
            ),
            false,
        );
    }

    private function databaseSearch(string $query, SearchSort $sort, string $locale, int $perPage, int $page): SearchResults
    {
        $listing = $this->catalog->filteredProducts(null, new ProductFilters(), $query, $sort->listingSort(), $locale, $perPage, ($page - 1) * $perPage);

        return new SearchResults(array_map(self::plainHit(...), $listing['cards']), $listing['total'], null, false);
    }

    /**
     * @return array<string, 'asc'|'desc'>
     */
    private function sortBy(SearchSort $sort): array
    {
        return match ($sort) {
            SearchSort::Relevance => [],
            SearchSort::Newest    => ['created_at' => 'desc'],
            SearchSort::PriceAsc  => ['price_min' => 'asc'],
            SearchSort::PriceDesc => ['price_min' => 'desc'],
        };
    }

    /**
     * The locale's documents, optionally one category (its documents carry
     * every category above theirs), and the facets. Every value is an
     * integer, a boolean or a known locale code, never user text.
     *
     * @return list<SearchFilter>
     */
    private function filters(string $locale, ?int $categoryId, ProductFilters $filters): array
    {
        $filter = [SearchFilter::equals('locale', $locale)];

        if ($categoryId !== null) {
            $filter[] = SearchFilter::equals('category_ids', $categoryId);
        }

        if ($filters->categoryIds !== []) {
            $filter[] = SearchFilter::in('category_ids', $filters->categoryIds);
        }

        // OR within an option, AND between options.
        foreach ($this->catalog->optionValueGroups($filters->valueIds, $locale) as $group) {
            $filter[] = SearchFilter::in('option_value_ids', array_keys($group['values']));
        }

        if ($filters->priceMin !== null) {
            $filter[] = SearchFilter::atLeast('price_min', $filters->priceMin);
        }

        if ($filters->priceMax !== null) {
            $filter[] = SearchFilter::atMost('price_min', $filters->priceMax);
        }

        if ($filters->inStock) {
            $filter[] = SearchFilter::equals('in_stock', true);
        }

        return $filter;
    }

    /**
     * @return list<SearchHit>
     */
    private function hits(SearchResponse $result, string $locale): array
    {
        $formatted = [];

        foreach ($result->hits as $hit) {
            $productId = $hit->document['product_id'] ?? 0;
            $productId = is_numeric($productId) ? (int) $productId : 0;

            if ($productId > 0) {
                $formatted[$productId] = $hit->formatted;
            }
        }

        $hits = [];

        foreach ($this->catalog->cardsFor(array_keys($formatted), $locale) as $card) {
            $name    = $formatted[$card->id]['name'] ?? '';
            $snippet = $formatted[$card->id]['short_description'] ?? '';

            $hits[] = SearchHit::of(
                $card,
                $name === '' ? esc($card->name) : Highlight::toHtml($name),
                $snippet === '' ? esc($card->shortDescription) : Highlight::toHtml($snippet),
            );
        }

        return $hits;
    }

    private static function plainHit(ProductCard $card): SearchHit
    {
        return SearchHit::of($card, esc($card->name), esc(PageMeta::summarise($card->shortDescription)));
    }

    private function facets(SearchResponse $result, ProductFilters $filters, string $locale, bool $withCategories): Facets
    {
        $distribution = $result->facetCounts;
        $groups       = [];

        if ($withCategories) {
            $counts = self::counts($distribution['category_ids'] ?? []);

            foreach ($filters->categoryIds as $selected) {
                $counts[$selected] ??= 0;
            }

            $options = [];

            foreach ($this->catalog->visibleCategoryViews(array_keys($counts), $locale) as $category) {
                $options[] = new FacetOption($category->id, $category->name, $counts[$category->id], in_array($category->id, $filters->categoryIds, true));
            }

            usort($options, static fn (FacetOption $a, FacetOption $b): int => [$b->count, $a->label] <=> [$a->count, $b->label]);

            if ($options !== []) {
                $groups[] = new FacetGroup(lang('Shop.search.categories'), 'category', $options);
            }
        }

        $groups = [...$groups, ...$this->valueGroups(self::counts($distribution['option_value_ids'] ?? []), $filters, $locale, true)];
        $stats  = $result->facetStats['price_min'] ?? [];

        return new Facets(
            $groups,
            isset($stats['min']) ? (int) $stats['min'] : null,
            isset($stats['max']) ? (int) $stats['max'] : null,
        );
    }

    /**
     * One group per option, with the selected values always listed.
     *
     * @param array<int, int|null> $counts  value id => matching products (null: unknown)
     * @param bool                 $counted whether the counts are known
     *
     * @return list<FacetGroup>
     */
    private function valueGroups(array $counts, ProductFilters $filters, string $locale, bool $counted): array
    {
        foreach ($filters->valueIds as $selected) {
            if (! array_key_exists($selected, $counts)) {
                $counts[$selected] = $counted ? 0 : null;
            }
        }

        $groups = [];

        foreach ($this->catalog->optionValueGroups(array_keys($counts), $locale) as $group) {
            $options = [];

            foreach ($group['values'] as $valueId => $name) {
                $options[] = new FacetOption($valueId, $name, $counts[$valueId] ?? null, in_array($valueId, $filters->valueIds, true));
            }

            $groups[] = new FacetGroup($group['option'], 'value', $options);
        }

        return $groups;
    }

    /**
     * @param array<array-key, mixed> $distribution facet value => count
     *
     * @return array<int, int>
     */
    private static function counts(array $distribution): array
    {
        $counts = [];

        foreach ($distribution as $value => $count) {
            if (is_numeric($value) && (int) $value > 0) {
                $counts[(int) $value] = (int) $count;
            }
        }

        return $counts;
    }
}
