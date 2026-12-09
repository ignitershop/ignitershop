<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use Transliterator;

/**
 * Turns a name into a URL slug: "Čučoriedkový džem 250 g" => "cucoriedkovy-dzem-250-g".
 *
 * Transliteration goes through intl, which maps accented letters the way
 * a reader of the language expects (ä => a, ľ => l), unlike CI's foreign-character
 * table which follows German (ä => ae).
 *
 * @internal
 */
final class Slugger
{
    public const int MAX_LENGTH = 191;

    public static function slugify(string $text, int $maxLength = self::MAX_LENGTH): string
    {
        $transliterator = Transliterator::create('Any-Latin; Latin-ASCII; Lower()');

        if ($transliterator instanceof Transliterator) {
            $ascii = (string) $transliterator->transliterate($text);
        } else {
            helper('text');
            $ascii = convert_accented_characters($text);
        }

        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');

        if (strlen($slug) > $maxLength) {
            $slug = rtrim(substr($slug, 0, $maxLength), '-');
        }

        return $slug;
    }

    /**
     * The slug with a numeric suffix ("-2", "-3", …) that still fits the
     * maximum length.
     */
    public static function withSuffix(string $slug, int $number, int $maxLength = self::MAX_LENGTH): string
    {
        $suffix = '-' . $number;

        return rtrim(substr($slug, 0, $maxLength - strlen($suffix)), '-') . $suffix;
    }
}
