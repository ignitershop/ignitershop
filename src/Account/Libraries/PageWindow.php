<?php

declare(strict_types=1);

namespace IgniterShop\Account\Libraries;

/**
 * Which page numbers a pager shows: every page while there are few, else the
 * first, the last and the neighbours of the current one, with a gap (null)
 * where pages are left out (1 … 4 5 6 … 12). A gap of a single page shows
 * that page instead.
 *
 * @internal
 */
final class PageWindow
{
    private const int ALL_UP_TO = 7;

    /**
     * @return list<int|null>
     */
    public static function pages(int $page, int $pages): array
    {
        if ($pages <= self::ALL_UP_TO) {
            return $pages < 1 ? [] : range(1, $pages);
        }

        $shown = array_unique([1, $page - 1, $page, $page + 1, $pages]);
        sort($shown);
        $shown = array_values(array_filter($shown, static fn (int $n): bool => $n >= 1 && $n <= $pages));

        $result = [];
        $last   = 0;

        foreach ($shown as $number) {
            if ($number - $last === 2) {
                $result[] = $last + 1;
            } elseif ($number - $last > 2) {
                $result[] = null;
            }
            $result[] = $number;
            $last     = $number;
        }

        return $result;
    }
}
