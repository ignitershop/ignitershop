<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;
use InvalidArgumentException;
use WeakMap;

/**
 * The one place that builds the URL of a category: its full path of slugs,
 * `/c/home/kitchen/pans`, in the language of the current request (or the
 * one asked for). Views and code that link to a category call this, never
 * `url_to('shop-category', $slug)`: a slug alone is no longer an address.
 *
 *     CategoryUrl::for($category)        // a CategoryView from the storefront
 *     CategoryUrl::for(12, 'en')         // by id, absolute URL in English
 */
final class CategoryUrl
{
    /**
     * A CategoryView of the storefront (current language) costs nothing.
     * An id, or a language other than the current one, reads the slugs of
     * that language once per request and the category tree once, so a loop
     * over many categories is cheap but not free; prefer the views the
     * catalog gives you.
     *
     * @param ?string $locale a language of the shop; null is the current request's
     *
     * @throws InvalidArgumentException when the category is not visible (hidden, inactive or below one), has no slug, or the language is not switched on
     */
    public static function for(CategoryView|int $category, ?string $locale = null): string
    {
        if ($category instanceof CategoryView && $locale === null) {
            return self::fromPath($category->urlPath());
        }

        $locale ??= service('request')->getLocale();
        $id = $category instanceof CategoryView ? $category->id : $category;

        if (! ShopLocales::isEnabled($locale)) {
            throw new InvalidArgumentException('Language ' . $locale . ' is not switched on.');
        }

        $path = self::catalog()->categoryPath($id, $locale);

        if ($path === null) {
            throw new InvalidArgumentException('Category ' . $id . ' has no storefront URL.');
        }

        return self::fromPath($path, $locale);
    }

    /**
     * The URL of a path of slugs already worked out for that locale
     * (CategoryView::$path, StorefrontCatalog::categoryPath()).
     */
    public static function fromPath(string $path, ?string $locale = null): string
    {
        if ($locale === null || $locale === service('request')->getLocale()) {
            return url_to('shop-category', $path);
        }

        return (new LocaleUrls())->route($locale, 'shop-category', $path) ?? url_to('shop-category', $path);
    }

    /**
     * One catalog (and so one category tree and one slug read) per request.
     */
    private static function catalog(): StorefrontCatalog
    {
        /** @var WeakMap<object, StorefrontCatalog>|null $catalogs */
        static $catalogs = null;
        $catalogs ??= new WeakMap();
        $request = service('request');

        return $catalogs[$request] ??= new StorefrontCatalog();
    }
}
