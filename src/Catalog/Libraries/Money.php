<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use InvalidArgumentException;

/**
 * The one place where euros typed into a form become integer cents and
 * back. Pure string arithmetic: an amount never passes through a float.
 *
 * Accepted input: digits with an optional decimal comma or dot and at most
 * two decimals ("24", "24,9", "24.90"). Spaces are ignored, so "1 249,00"
 * works. Negative amounts and thousands separators other than a space are
 * refused.
 *
 * @internal
 */
final class Money
{
    /**
     * The largest amount that fits an INT UNSIGNED column, in cents.
     */
    public const int MAX_CENTS = 4_294_967_295;

    private const string PATTERN = '/^(\d+)(?:[.,](\d{1,2}))?$/';

    public static function isValidEuros(string $euros): bool
    {
        $normalised = self::normalise($euros);

        if (preg_match(self::PATTERN, $normalised, $parts) !== 1) {
            return false;
        }

        // Compare as strings of digits, so no amount overflows an int first.
        $cents = ltrim($parts[1] . str_pad($parts[2] ?? '', 2, '0'), '0');
        $max   = (string) self::MAX_CENTS;

        return strlen($cents) < strlen($max) || (strlen($cents) === strlen($max) && strcmp($cents, $max) <= 0);
    }

    /**
     * "24,90" => 2490
     *
     * @throws InvalidArgumentException when the amount is not a valid euro amount
     */
    public static function toCents(string $euros): int
    {
        if (! self::isValidEuros($euros)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid euro amount.', $euros));
        }

        preg_match(self::PATTERN, self::normalise($euros), $parts);

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /**
     * An optional field: an empty string is null.
     *
     * @throws InvalidArgumentException
     */
    public static function toCentsOrNull(?string $euros): ?int
    {
        if ($euros === null || trim($euros) === '') {
            return null;
        }

        return self::toCents($euros);
    }

    /**
     * 2490 => "24,90", the value of a form field. The forms use a decimal
     * comma; pass "." for English. toCents() accepts both.
     */
    public static function toEuros(int $cents, string $decimalSeparator = ','): string
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('An amount in cents cannot be negative.');
        }

        return intdiv($cents, 100) . $decimalSeparator . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function normalise(string $euros): string
    {
        return str_replace([' ', "\u{00A0}"], '', trim($euros));
    }
}
