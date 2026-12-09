<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use Locale;

/**
 * Names of languages by their locale code, in a given language (intl), so
 * every locale a shop enables gets a name without a language file listing
 * it: "Slovak" in English, "Slovenčina" in Slovak. The first letter is
 * capitalised, as a label needs it. The upper-cased code stands in when
 * intl is missing or does not know the code.
 */
final class LanguageNames
{
    /**
     * @param string|null $displayLocale the language to name it in; null: the current one
     */
    public static function name(string $locale, ?string $displayLocale = null): string
    {
        $locale = trim($locale);

        if ($locale === '') {
            return '';
        }

        if (! class_exists(Locale::class)) {
            return strtoupper($locale);
        }

        $displayLocale ??= service('language')->getLocale();
        $name = Locale::getDisplayLanguage($locale, $displayLocale);

        if ($name === false || $name === '' || strcasecmp($name, $locale) === 0) {
            return strtoupper($locale);
        }

        return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }
}
