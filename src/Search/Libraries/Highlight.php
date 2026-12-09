<?php

declare(strict_types=1);

namespace IgniterShop\Search\Libraries;

/**
 * Highlighted matches from a search engine, made safe for HTML.
 *
 * Engines wrap the matches of a SearchQuery's `highlight` attributes in
 * two characters from the Unicode private use area, which the indexers
 * strip from every text they send, so only the engine can put them there.
 * The text is escaped first and only then are the markers turned into
 * <mark>: nothing from the index ever reaches the page as raw HTML.
 */
final class Highlight
{
    public const string PRE  = "\u{E000}";
    public const string POST = "\u{E001}";

    /**
     * Escaped HTML with the matches in <mark>.
     */
    public static function toHtml(string $formatted): string
    {
        $html = esc(self::balanced($formatted));

        return str_replace([self::PRE, self::POST], ['<mark>', '</mark>'], $html);
    }

    /**
     * The text without markers, for a field that is shown unhighlighted.
     */
    public static function plain(string $formatted): string
    {
        return str_replace([self::PRE, self::POST], '', $formatted);
    }

    /**
     * Removes the markers from a text before it is indexed.
     */
    public static function strip(string $text): string
    {
        return self::plain($text);
    }

    /**
     * Drops markers that would not pair up (a cropped text can cut one
     * off), so the <mark> elements are always well formed.
     */
    private static function balanced(string $formatted): string
    {
        $result = '';
        $open   = false;

        foreach (preg_split('//u', $formatted, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            if ($char === self::PRE) {
                if ($open) {
                    continue;
                }

                $open = true;
            } elseif ($char === self::POST) {
                if (! $open) {
                    continue;
                }

                $open = false;
            }

            $result .= $char;
        }

        return $open ? $result . self::POST : $result;
    }
}
