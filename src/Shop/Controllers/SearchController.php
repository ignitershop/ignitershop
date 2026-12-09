<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Search\Config\Search as SearchConfig;
use IgniterShop\Shop\Enums\SearchSort;
use IgniterShop\Shop\Services\ProductSearch;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\Pagination;
use IgniterShop\Shop\ViewModels\ProductFilters;
use IgniterShop\Shop\ViewModels\SearchResults;

/**
 * Storefront search: the results page (`search?q=`) with facets, sorting
 * and pagination, and the live results under the header search field.
 * Without a query the page lists all the shop's own products, the target
 * of the "all products" links.
 *
 * Both work without JavaScript (a plain GET form); with htmx the filters
 * swap only the results (`#search-results`) and typing in the header
 * fills `#search-suggestions`.
 */
class SearchController extends ShopController
{
    public const int PER_PAGE         = 24;
    public const int MAX_QUERY_LENGTH = 100;

    private ?ProductSearch $search = null;

    public function index(): string
    {
        $query    = self::query($this->request->getGet('q'));
        $filters  = ProductFilters::fromQuery($this->getQuery());
        $sort     = SearchSort::fromQuery($this->request->getGet('sort'));
        $page     = Pagination::pageFrom($this->request->getGet('page'));
        $min      = $this->search()->minQueryLength();
        $all      = $query === '';
        $tooShort = ! $all && mb_strlen($query) < $min;

        $results = match (true) {
            $tooShort => SearchResults::none(),
            $all      => $this->search()->allProducts($filters, $sort, $this->locale(), self::PER_PAGE, $page),
            default   => $this->search()->search($query, $filters, $sort, $this->locale(), self::PER_PAGE, $page),
        };

        $pagination = new Pagination($page, self::PER_PAGE, $results->total);
        $sortUrls   = [];

        foreach (SearchSort::cases() as $option) {
            // Without a query nothing is more relevant than the rest
            if ($all && $option === SearchSort::Relevance) {
                continue;
            }

            $sortUrls[$option->value] = self::url($query, $filters, $option, 1);
        }

        $data = [
            'meta' => new PageMeta(
                $all ? lang('Shop.search.all') : lang('Shop.search.resultsFor', [$query]),
                '',
                self::url($query, new ProductFilters(), SearchSort::Relevance, 1),
            ),
            'query'       => $query,
            'tooShort'    => $tooShort,
            'minLength'   => $min,
            'results'     => $results,
            'filters'     => $filters,
            'sort'        => $sort,
            'sortUrls'    => $sortUrls,
            'shownSort'   => $all && $sort === SearchSort::Relevance ? SearchSort::Newest : $sort,
            'pagination'  => $pagination,
            'clearUrl'    => self::url($query, new ProductFilters(), $sort, 1),
            'previousUrl' => $pagination->hasPrevious() ? self::url($query, $filters, $sort, $page - 1) : null,
            'nextUrl'     => $pagination->hasNext() ? self::url($query, $filters, $sort, $page + 1) : null,
        ];

        return $this->render($this->wantsFragment() ? '_search_results' : 'search', $data);
    }

    /**
     * The live results fragment; without htmx, the results page.
     */
    public function suggest(): RedirectResponse|string
    {
        $query = self::query($this->request->getGet('q'));

        if (! $this->wantsFragment()) {
            return redirect()->to(self::url($query, new ProductFilters(), SearchSort::Relevance, 1));
        }

        $searched = mb_strlen($query) >= $this->search()->minQueryLength();

        return $this->render('_search_suggest', [
            'query'    => $query,
            'searched' => $searched,
            'hits'     => $searched ? $this->search()->suggest($query, $this->locale(), max(1, config(SearchConfig::class)->suggestLimit)) : [],
            'allUrl'   => self::url($query, new ProductFilters(), SearchSort::Relevance, 1),
        ]);
    }

    /**
     * A search URL; defaults stay out of the query.
     */
    public static function url(string $query, ProductFilters $filters, SearchSort $sort, int $page): string
    {
        $params = ['q' => $query, ...$filters->toQuery()];

        if ($sort !== SearchSort::Relevance) {
            $params['sort'] = $sort->value;
        }

        if ($page > 1) {
            $params['page'] = $page;
        }

        return url_to('search') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function search(): ProductSearch
    {
        return $this->search ??= new ProductSearch($this->catalog());
    }

    /**
     * @return array<string, mixed>
     */
    private function getQuery(): array
    {
        $get = $this->request->getGet();

        return is_array($get) ? $get : [];
    }

    /**
     * Trimmed, one line, at most MAX_QUERY_LENGTH characters.
     */
    private static function query(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $query = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_substr($query, 0, self::MAX_QUERY_LENGTH);
    }
}
