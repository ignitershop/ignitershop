<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Core\Libraries\ShopLocales;

/**
 * Absolute URLs of a named route in a given locale, for hreflang links, the
 * sitemap and the language switcher. The shop's languages that are
 * switched on have URLs (ShopLocales): the default one without a prefix,
 * the others under `/<locale>/`.
 *
 * @internal
 */
final class LocaleUrls
{
    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return ShopLocales::enabled();
    }

    public function route(string $locale, string $routeName, string ...$params): ?string
    {
        if (! ShopLocales::isEnabled($locale)) {
            return null;
        }

        // The route of that locale itself, not the current page's language
        $path = service('routes')->reverseRoute(ShopLocales::routeName($locale, $routeName), ...$params);

        if (! is_string($path)) {
            return null;
        }

        // A language's home page is "/en/", like the default one is "/"
        $path = ltrim($path, '/');

        if ($path === rtrim(ShopLocales::prefix($locale), '/') && $path !== '') {
            $path .= '/';
        }

        return site_url($path);
    }

    /**
     * Absolute URL per locale of a route whose parameters differ by locale
     * (a slug). Locales left out of $params are skipped: a record without
     * its own slug in a locale would only show the default locale's text.
     *
     * @param array<string, list<string>> $params locale => route parameters
     *
     * @return array<string, string> locale => URL
     */
    public function each(string $routeName, array $params): array
    {
        $urls = [];

        foreach ($this->locales() as $locale) {
            if (! isset($params[$locale])) {
                continue;
            }

            $url = $this->route($locale, $routeName, ...$params[$locale]);

            if ($url !== null) {
                $urls[$locale] = $url;
            }
        }

        return $urls;
    }

    /**
     * hreflang => URL links for the <head>, with x-default for the default
     * locale. Empty unless the page exists in two locales or more.
     *
     * @param array<string, list<string>> $params locale => route parameters
     *
     * @return array<string, string>
     */
    public function alternates(string $routeName, array $params): array
    {
        $links = $this->each($routeName, $params);

        // The language switcher links to the same page in the other languages
        service('pageAlternates')->set($links);

        if (count($links) < 2) {
            return [];
        }

        $default = config('App')->defaultLocale;

        if (isset($links[$default])) {
            $links['x-default'] = $links[$default];
        }

        return $links;
    }
}
