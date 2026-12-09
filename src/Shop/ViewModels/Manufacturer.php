<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use Locale;

/**
 * The manufacturer named on a product page (GPSR, Regulation 2023/988
 * art. 19): name, postal address and e-mail. The seller makes the products
 * himself, so these are the seller details.
 *
 * @internal
 */
final readonly class Manufacturer
{
    /**
     * @param list<string> $addressLines street, postcode and city, country
     */
    public function __construct(
        public string $name,
        public array $addressLines,
        public string $email,
    ) {
    }

    /**
     * @param array<string, string|null> $seller SellerSettings::all()
     */
    public static function fromSeller(array $seller, string $locale): self
    {
        $country = (string) ($seller['countryCode'] ?? '');
        $lines   = [
            trim((string) ($seller['street'] ?? '')),
            trim(($seller['zip'] ?? '') . ' ' . ($seller['city'] ?? '')),
            $country === '' ? '' : self::countryName($country, $locale),
        ];

        return new self(
            trim((string) ($seller['companyName'] ?? '')),
            array_values(array_filter($lines, static fn (string $line): bool => $line !== '')),
            trim((string) ($seller['email'] ?? '')),
        );
    }

    public static function countryName(string $code, string $locale): string
    {
        $name = Locale::getDisplayRegion('-' . $code, $locale);

        return $name === false || $name === '' || $name === $code ? strtoupper($code) : $name;
    }
}
