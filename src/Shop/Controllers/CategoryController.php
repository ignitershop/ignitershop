<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Shop\Data\SlugMatch;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Libraries\CategoryPageBuilder;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\Services\ProductSearch;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\Pagination;
use IgniterShop\Shop\ViewModels\ProductFilters;

class CategoryController extends ShopController
{
    public const int PER_PAGE = 24;

    /**
     * Lists the products of a category and of every category below it,
     * with facet filters (option values, price, in stock). The address is
     * the category's path of slugs (`home/kitchen`): the last slug finds
     * the category (slugs are unique per language), and a path that is not
     * its own (an old flat `/c/kitchen`, a wrong parent, a former slug)
     * redirects with 301 to the real one, keeping the query string.
     * Inactive categories, and those below an inactive one, are a 404. An
     * htmx request from the filters gets only the listing.
     */
    public function show(string ...$segments): RedirectResponse|string
    {
        // The router splits `show/$1` at every slash, so the path arrives as its segments
        // (or as one parameter holding slashes, with the multiple-segments option on)
        $segments = array_values(array_filter(explode('/', implode('/', $segments)), static fn (string $segment): bool => $segment !== ''));
        $path     = implode('/', $segments);
        $match    = $segments === [] ? null : $this->catalog()->categoryBySlug($segments[count($segments) - 1], $this->locale());

        if (! $match instanceof SlugMatch) {
            throw PageNotFoundException::forPageNotFound();
        }

        $canonical = $this->catalog()->categoryPath($match->id, $this->locale());

        if ($canonical === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($canonical !== $path) {
            $query = (string) $this->request->getServer('QUERY_STRING');
            $query = $query !== '' ? $query : $this->request->getUri()->getQuery();

            return redirect()->to(CategoryUrl::fromPath($canonical) . ($query === '' ? '' : '?' . $query), 301);
        }

        $sort    = ProductSort::fromQuery($this->request->getGet('sort'));
        $page    = Pagination::pageFrom($this->request->getGet('page'));
        $get     = $this->request->getGet();
        $filters = ProductFilters::fromQuery(is_array($get) ? $get : []);
        // The category itself is the scope; a category filter has no place here.
        $filters = new ProductFilters([], $filters->valueIds, $filters->priceMin, $filters->priceMax, $filters->inStock);

        $category = $this->catalog()->category($match->id, $this->locale());

        if (! $category instanceof CategoryView) {
            throw PageNotFoundException::forPageNotFound();
        }

        $listing = (new ProductSearch($this->catalog()))->categoryListing(
            $category->id,
            $this->catalog()->categoryWithDescendants($category->id),
            $filters,
            $sort,
            $this->locale(),
            self::PER_PAGE,
            $page,
        );
        $data = (new CategoryPageBuilder($this->catalog(), $this->localeUrls()))
            ->data($category, $listing, $filters, $sort, new Pagination($page, self::PER_PAGE, $listing->total), $this->locale());

        return $this->render($this->wantsFragment() ? '_category_results' : 'category', $data);
    }
}
