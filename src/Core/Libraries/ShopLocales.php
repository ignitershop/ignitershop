<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Throwable;

/**
 * The shop's languages as URLs see them.
 *
 * The default locale (`App::$defaultLocale`) has no prefix: `/p/slug`.
 * Every other supported locale (`App::$supportedLocales`) has its code as
 * a prefix: `/en/p/slug`. A prefixed locale answers only while it is
 * switched on in Settings › Languages (`setting('Languages.enabled')`);
 * a shop with one language has no prefixes at all.
 */
final class ShopLocales
{
    public static function default(): string
    {
        return config('App')->defaultLocale;
    }

    /**
     * Locales with a URL prefix: the supported ones other than the
     * default, whether switched on or not (routes exist for all of them).
     *
     * @return list<string>
     */
    public static function prefixed(): array
    {
        $default = self::default();

        return array_values(array_filter(
            array_unique(config('App')->supportedLocales),
            static fn (string $locale): bool => $locale !== $default,
        ));
    }

    /**
     * The default locale and the prefixed ones switched on.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        try {
            $chosen = setting('Languages.enabled');
        } catch (Throwable) {
            // No settings table yet (installing): the default locale only
            $chosen = [];
        }

        $chosen = is_array($chosen) ? $chosen : [];

        return [self::default(), ...array_values(array_filter(self::prefixed(), static fn (string $locale): bool => in_array($locale, $chosen, true)))];
    }

    public static function isEnabled(string $locale): bool
    {
        return in_array($locale, self::enabled(), true);
    }

    /**
     * The URL path prefix of a locale: '' for the default one, 'en/' else.
     */
    public static function prefix(string $locale): string
    {
        return $locale === self::default() ? '' : $locale . '/';
    }

    /**
     * The name of a route in a locale: the route as given for the default
     * locale, `en:<name>` for a prefixed one (LocalisedRoutes).
     */
    public static function routeName(string $locale, string $name): string
    {
        return $locale === self::default() ? $name : $locale . ':' . $name;
    }
}
