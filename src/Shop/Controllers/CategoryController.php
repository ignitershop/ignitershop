<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Shop\Data\SlugMatch;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\Libraries\CategoryPageBuilder;
use IgniterShop\Shop\Services\ProductSearch;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\Pagination;
use IgniterShop\Shop\ViewModels\ProductFilters;

class CategoryController extends ShopController
{
    public const int PER_PAGE = 24;

    /**
     * Lists the products of a category and of every category below it,
     * with facet filters (option values, price, in stock). Inactive
     * categories, and those below an inactive one, are a 404. An htmx
     * request from the filters gets only the listing.
     */
    public function show(string $slug): RedirectResponse|string
    {
        $match = $this->catalog()->categoryBySlug($slug, $this->locale());

        if (! $match instanceof SlugMatch) {
            throw PageNotFoundException::forPageNotFound();
        }

        $sort    = ProductSort::fromQuery($this->request->getGet('sort'));
        $page    = Pagination::pageFrom($this->request->getGet('page'));
        $get     = $this->request->getGet();
        $filters = ProductFilters::fromQuery(is_array($get) ? $get : []);
        // The category itself is the scope; a category filter has no place here.
        $filters = new ProductFilters([], $filters->valueIds, $filters->priceMin, $filters->priceMax, $filters->inStock);

        if (! $match->isCanonical($slug)) {
            return redirect()->to(CategoryPageBuilder::url($match->canonicalSlug, $sort, $page, $filters), 301);
        }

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
