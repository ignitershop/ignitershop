<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Shop\Data\SlugMatch;
use IgniterShop\Shop\Libraries\ProductPageBuilder;
use IgniterShop\Shop\ViewModels\ProductView;

class ProductController extends ShopController
{
    /**
     * Drafts, archived, deleted and unknown products are all a plain 404,
     * so a URL never reveals that an unpublished product exists.
     */
    public function show(string $slug): RedirectResponse|string
    {
        $match = $this->catalog()->productBySlug($slug, $this->locale());

        if (! $match instanceof SlugMatch) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $match->isCanonical($slug)) {
            return redirect()->to(url_to('shop-product', $match->canonicalSlug), 301);
        }

        $product = $this->catalog()->product($match->id, $this->locale());

        if (! $product instanceof ProductView) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->render('product', (new ProductPageBuilder($this->catalog(), $this->localeUrls()))->data($product, $this->locale()));
    }
}
