<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Core\Libraries\LanguageNames;
use IgniterShop\Core\Libraries\ShopLocales;

/**
 * The links of the language switcher: the current page in each language
 * the shop runs in.
 *
 * - A page with its own address in every language (a product, a category,
 *   a content page) uses the URLs its controller worked out
 *   (PageAlternates).
 * - Any other localised page (cart, checkout, account, search) keeps its
 *   route and parameters and only changes the language prefix, with the
 *   query string.
 * - Where the page does not exist in a language, the link goes to that
 *   language's home page.
 *
 * Empty for a shop in one language.
 *
 * @internal
 */
final readonly class LanguageSwitcher
{
    /**
     * Routes whose parameter is a slug of one language; they never swap
     * their prefix, a slug of another language would not be found.
     */
    private const array SLUG_ROUTES = ['shop-product', 'shop-category', 'page'];

    public function __construct(private LocaleUrls $urls = new LocaleUrls())
    {
    }

    /**
     * @return list<array{locale: string, code: string, name: string, url: string, current: bool}>
     */
    public function links(): array
    {
        $locales = ShopLocales::enabled();

        if (count($locales) < 2) {
            return [];
        }

        $current    = service('request')->getLocale();
        $alternates = service('pageAlternates')->all();
        $links      = [];

        // Read once: the next request starts without them, even where the
        // service outlives a request (tests, a worker that keeps services)
        service('pageAlternates')->set([]);

        foreach ($locales as $locale) {
            $url = $alternates[$locale] ?? $this->sameRoute($locale) ?? $this->urls->route($locale, 'home');

            if ($url === null) {
                continue;
            }

            $links[] = [
                'locale'  => $locale,
                'code'    => strtoupper($locale),
                'name'    => self::name($locale),
                'url'     => $url,
                'current' => $locale === $current,
            ];
        }

        return $links;
    }

    /**
     * The current route in another language, when it is a localised route
     * whose parameters mean the same in every language.
     */
    private function sameRoute(string $locale): ?string
    {
        $options = service('router')->getMatchedRouteOptions();
        $name    = is_array($options) && is_string($options['as'] ?? null) ? $options['as'] : '';

        // "en:cart" is the English variant of "cart"
        $name = str_contains($name, ':') ? substr($name, (int) strpos($name, ':') + 1) : $name;

        if ($name === '' || in_array($name, self::SLUG_ROUTES, true)) {
            return null;
        }

        $params = array_map(strval(...), service('router')->params());
        $url    = $this->urls->route($locale, $name, ...$params);

        if ($url === null) {
            return null;
        }

        $query = (string) service('request')->getServer('QUERY_STRING');

        return $query === '' ? $url : $url . '?' . $query;
    }

    /**
     * The language's own name, as its speakers write it: "slovenčina", "English".
     */
    private static function name(string $locale): string
    {
        return LanguageNames::name($locale, $locale);
    }
}
