<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Validation;

use IgniterShop\Catalog\Libraries\Gtin;
use IgniterShop\Catalog\Libraries\Money;

/**
 * Validation rules for catalog forms.
 *
 * @internal
 */
final class CatalogRules
{
    /**
     * A euro amount as typed into a form ("24,90"), convertible to cents by
     * Money::toCents(). Combine with permit_empty for an optional field.
     */
    public function euros(?string $str = null, ?string &$error = null): bool
    {
        if ($str !== null && Money::isValidEuros($str)) {
            return true;
        }

        $line  = lang('Catalog.validation.money');
        $error = is_string($line) ? $line : 'Catalog.validation.money';

        return false;
    }

    /**
     * A compare-at ("was") price must be higher than the selling price in the
     * field named by the parameter, otherwise it is not a discount (and the
     * Omnibus line would be misleading). Empty or invalid input is left to
     * permit_empty and euros.
     *
     * @param array<string, mixed> $data
     */
    public function euros_greater_than(?string $str, string $field, array $data, ?string &$error = null): bool
    {
        $other = $data[$field] ?? null;

        if ($str === null || trim($str) === '' || ! Money::isValidEuros($str) || ! is_string($other) || ! Money::isValidEuros($other)) {
            return true;
        }

        if (Money::toCents($str) > Money::toCents($other)) {
            return true;
        }

        $line  = lang('Catalog.validation.comparePriceHigher');
        $error = is_string($line) ? $line : 'Catalog.validation.comparePriceHigher';

        return false;
    }

    /**
     * A GTIN (EAN) with a valid check digit. Combine with permit_empty for an
     * optional field.
     */
    public function gtin(?string $str = null, ?string &$error = null): bool
    {
        if ($str !== null && Gtin::isValid($str)) {
            return true;
        }

        $line  = lang('Catalog.validation.gtin');
        $error = is_string($line) ? $line : 'Catalog.validation.gtin';

        return false;
    }
}
