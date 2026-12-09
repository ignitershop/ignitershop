<?php

declare(strict_types=1);

namespace IgniterShop\Testing;

use LogicException;

/**
 * The languages of the shop a test runs in, so the same test passes in the
 * package's own English test shop and in an installation whose default
 * language is another one:
 *
 *     $products->create($data, [
 *         Locales::default() => ['name' => 'Linen shirt'],
 *         Locales::second()  => ['name' => 'Ľanová košeľa'],
 *     ]);
 *     $this->get(Locales::second() . '/c/shirts');
 *
 * Copy is asserted with `lang()`, in the second language with
 * `lang('Domain.key', [], Locales::second())`.
 */
final class Locales
{
    /**
     * The shop's default language (`App::$defaultLocale`), served without
     * a URL prefix.
     */
    public static function default(): string
    {
        return config('App')->defaultLocale;
    }

    /**
     * The first other language the installation supports
     * (`App::$supportedLocales`), served under its URL prefix.
     */
    public static function second(): string
    {
        $default = self::default();
        $others  = array_values(array_filter(
            array_unique(config('App')->supportedLocales),
            static fn (string $locale): bool => $locale !== $default,
        ));
        sort($others);

        if ($others === []) {
            throw new LogicException('The tests need a shop with a second language in App::$supportedLocales.');
        }

        return $others[0];
    }
}
