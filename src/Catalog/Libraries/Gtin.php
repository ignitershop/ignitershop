<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

/**
 * GTIN (EAN-8, UPC-A, EAN-13, GTIN-14): digits with a valid check digit.
 *
 * @internal
 */
final class Gtin
{
    public static function isValid(string $gtin): bool
    {
        if (preg_match('/^(\d{8}|\d{12,14})$/', $gtin) !== 1) {
            return false;
        }

        $digits = array_map(intval(...), str_split($gtin));
        $check  = array_pop($digits);
        $sum    = 0;

        // From the right: weight 3, 1, 3, 1, …
        foreach (array_reverse($digits) as $index => $digit) {
            $sum += $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
    }
}
