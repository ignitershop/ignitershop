<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * How many times the items of the running band on the home page are listed
 * in one track, so that the track is at least as wide as the widest
 * realistic screen and the band is never half empty.
 *
 * The width is a rough estimate (characters times an average glyph width at
 * the smallest font size of the band, plus the gaps), made on the server so
 * the band looks right without JavaScript; shop-ui.js then measures the
 * real track and sets the speed.
 *
 * @internal
 */
final class MarqueeBand
{
    /**
     * The width one track must reach, in pixels: the band is full-bleed, so
     * it must cover the widest screens (5120 CSS px) too.
     */
    public const int MIN_WIDTH = 5120;

    /**
     * Average width of a bold uppercase letter with its spacing, in pixels at
     * the band's smallest font size (18 px); the larger size only makes the
     * track wider.
     */
    private const float GLYPH_WIDTH = 14.4;

    /**
     * Gap on both sides of the separator, plus the separator itself.
     */
    private const int ITEM_EXTRA = 82;

    /**
     * @param list<array{label: string, url: string|null}> $items
     *
     * @return int at least 1
     */
    public static function repeats(array $items): int
    {
        $width = self::width($items);

        if ($width <= 0.0) {
            return 1;
        }

        return max(1, (int) ceil(self::MIN_WIDTH / $width));
    }

    /**
     * The estimated width of the items listed once, in pixels.
     *
     * @param list<array{label: string, url: string|null}> $items
     */
    public static function width(array $items): float
    {
        $width = 0.0;

        foreach ($items as $item) {
            $length = function_exists('grapheme_strlen') ? grapheme_strlen($item['label']) : false;
            $width += ($length === false ? mb_strlen($item['label']) : $length) * self::GLYPH_WIDTH + self::ITEM_EXTRA;
        }

        return $width;
    }
}
