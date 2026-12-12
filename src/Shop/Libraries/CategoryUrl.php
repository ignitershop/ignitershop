<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;
use InvalidArgumentException;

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
     * @param ?string $locale a language of the shop; null is the current request's
     *
     * @throws InvalidArgumentException when the category is not visible, or has no slug in that language's path
     */
    public static function for(CategoryView|int $category, ?string $locale = null): string
    {
        if ($category instanceof CategoryView && $locale === null) {
            return self::fromPath($category->urlPath());
        }

        $locale ??= service('request')->getLocale();
        $id   = $category instanceof CategoryView ? $category->id : $category;
        $path = (new StorefrontCatalog())->categoryPath($id, $locale);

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
}
