<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

/**
 * The name a review is published under by default: the first name and the
 * initial of the last one ("Jana K."), so a full name is never published
 * unless the customer types it.
 *
 * @internal
 */
final class AuthorName
{
    public static function short(?string $firstName, ?string $lastName = null): string
    {
        $first = trim((string) $firstName);
        $last  = trim((string) $lastName);

        // A full name in one field: "Jana Nováková"
        if ($last === '' && preg_match('/\s/u', $first) === 1) {
            $parts = preg_split('/\s+/u', $first) ?: [];
            $last  = (string) array_pop($parts);
            $first = implode(' ', $parts);
        }

        if ($first === '') {
            return $last === '' ? '' : mb_strtoupper(mb_substr($last, 0, 1)) . '.';
        }

        return $last === '' ? $first : $first . ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.';
    }
}
