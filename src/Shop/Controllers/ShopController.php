<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Shop\Libraries\LocaleUrls;
use IgniterShop\Shop\Services\StorefrontCatalog;

/**
 * Base of the storefront pages: the catalog read in the request locale.
 * The header comes from the shop layout (IgniterShop\Shop\Cells\Header).
 */
abstract class ShopController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    private ?StorefrontCatalog $catalog = null;
    private ?LocaleUrls $localeUrls     = null;

    protected function catalog(): StorefrontCatalog
    {
        return $this->catalog ??= new StorefrontCatalog();
    }

    protected function localeUrls(): LocaleUrls
    {
        return $this->localeUrls ??= new LocaleUrls();
    }

    protected function locale(): string
    {
        return $this->request->getLocale();
    }

    /**
     * Route parameters per locale for LocaleUrls.
     *
     * @param array<string, string> $slugs locale => slug
     *
     * @return array<string, list<string>>
     */
    protected static function slugParams(array $slugs): array
    {
        return array_map(static fn (string $slug): array => [$slug], $slugs);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data): string
    {
        return view('IgniterShop\Shop\Views\Shop\\' . $view, $data);
    }
}
