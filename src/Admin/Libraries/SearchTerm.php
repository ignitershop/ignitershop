<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Libraries;

/**
 * Helpers for admin search providers.
 */
final class SearchTerm
{
    /**
     * Value for the Query Builder's like(): its % and _ wildcards become
     * literal characters. The builder binds the value and adds
     * `ESCAPE '!'`, but does not escape the wildcards itself, so "%" would
     * otherwise match every row.
     */
    public static function like(string $value): string
    {
        $char = db_connect()->likeEscapeChar;

        return str_replace([$char, '%', '_'], [$char . $char, $char . '%', $char . '_'], $value);
    }

    /**
     * The words of a query, for "every word has to match" searches.
     *
     * @return list<string>
     */
    public static function words(string $query): array
    {
        return preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
