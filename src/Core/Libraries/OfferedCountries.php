<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

/**
 * Which countries the shop sells to: Config\Checkout::$countries in their
 * order, else the seller's country, else every country. The rule lives
 * here so that domains that must not depend on Checkout (the product page's
 * shipping data) and the checkout's address forms (CheckoutCountries) agree.
 */
final class OfferedCountries
{
    /**
     * @param list<string> $configured Config\Checkout::$countries
     * @param string       $home       the seller's ISO country, '' for none
     *
     * @return list<string>|null null: every country
     */
    public static function codes(array $configured, string $home): ?array
    {
        $codes = array_values(array_unique(array_filter(array_map(self::code(...), $configured), static fn (string $code): bool => $code !== '')));

        if ($codes !== []) {
            return $codes;
        }

        $home = self::code($home);

        return $home !== '' ? [$home] : null;
    }

    /**
     * The same from the shop's own configuration.
     *
     * @return list<string>|null null: every country
     */
    public static function current(string $home): ?array
    {
        // Through the settings, which fall back to Config\Checkout: Core knows no domain
        $setting    = setting('Checkout.countries');
        $configured = is_array($setting) ? $setting : [];

        return self::codes($configured, $home);
    }

    private static function code(mixed $value): string
    {
        $code = is_string($value) ? strtoupper(trim($value)) : '';

        return preg_match('/\A[A-Z]{2}\z/', $code) === 1 ? $code : '';
    }
}
