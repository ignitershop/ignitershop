<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Libraries;

use InvalidArgumentException;

/**
 * Kilograms typed into a form become integer grams and back. Pure string
 * arithmetic, like Catalog's Money: a weight never passes through a float.
 *
 * Accepted input: up to six digits with an optional decimal comma or dot
 * and at most three decimals ("30", "1,5", "0.250"). Spaces are ignored.
 *
 * @internal
 */
final class Weight
{
    private const string PATTERN = '/^(\d{1,6})(?:[.,](\d{1,3}))?$/';

    public static function isValidKilograms(string $kilograms): bool
    {
        return preg_match(self::PATTERN, self::normalise($kilograms)) === 1;
    }

    /**
     * "1,25" => 1250
     *
     * @throws InvalidArgumentException when the weight is not valid
     */
    public static function toGrams(string $kilograms): int
    {
        if (preg_match(self::PATTERN, self::normalise($kilograms), $parts) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid weight in kilograms.', $kilograms));
        }

        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    /**
     * 1250 => "1,25", 30000 => "30": the value of a form field, without
     * trailing zeros. Pass "." for English; toGrams() accepts both.
     */
    public static function toKilograms(int $grams, string $decimalSeparator = ','): string
    {
        if ($grams < 0) {
            throw new InvalidArgumentException('A weight cannot be negative.');
        }

        $decimals = rtrim(str_pad((string) ($grams % 1000), 3, '0', STR_PAD_LEFT), '0');

        return intdiv($grams, 1000) . ($decimals === '' ? '' : $decimalSeparator . $decimals);
    }

    private static function normalise(string $kilograms): string
    {
        return str_replace([' ', "\u{00A0}"], '', trim($kilograms));
    }
}
