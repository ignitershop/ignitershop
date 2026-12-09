<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Locale;

/**
 * Names of countries by their ISO 3166-1 alpha-2 code, in a given
 * language (intl). The upper-cased code stands in when intl is missing or
 * does not know the code.
 */
final class CountryNames
{
    public static function name(string $code, string $locale): string
    {
        $code = strtoupper(trim($code));

        if ($code === '' || ! class_exists(Locale::class)) {
            return $code;
        }

        $name = Locale::getDisplayRegion('-' . $code, $locale);

        return $name === false || $name === '' || $name === $code ? $code : $name;
    }
}
