<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Libraries;

use IgniterShop\Customers\Contracts\BusinessIdFormatInterface;
use IgniterShop\Customers\Enums\BusinessIdType;

/**
 * The format for a country without one of its own, and for an unknown
 * country.
 *
 * Company and tax ids are 2 to 20 letters and digits, which may be
 * separated by spaces, dots, slashes and hyphens ("HRB 12345",
 * "12/345/67890", "CZ12345678").
 *
 * A VAT id of a country in the EU VAT area has the form the VIES system
 * knows: the country prefix followed by 2 to 12 letters and digits. The
 * prefix is the ISO code of the country, except for Greece, which uses EL.
 * Elsewhere a VAT id is checked like the other two.
 *
 * @internal
 */
final readonly class GenericBusinessIdFormat implements BusinessIdFormatInterface
{
    /**
     * Countries whose VAT ids carry a country prefix (the member states of
     * the EU) and that prefix.
     */
    public const array VAT_PREFIXES = [
        'AT' => 'AT', 'BE' => 'BE', 'BG' => 'BG', 'CY' => 'CY', 'CZ' => 'CZ', 'DE' => 'DE', 'DK' => 'DK',
        'EE' => 'EE', 'ES' => 'ES', 'FI' => 'FI', 'FR' => 'FR', 'GR' => 'EL', 'HR' => 'HR', 'HU' => 'HU',
        'IE' => 'IE', 'IT' => 'IT', 'LT' => 'LT', 'LU' => 'LU', 'LV' => 'LV', 'MT' => 'MT', 'NL' => 'NL',
        'PL' => 'PL', 'PT' => 'PT', 'RO' => 'RO', 'SE' => 'SE', 'SI' => 'SI', 'SK' => 'SK',
    ];

    private const string LOOSE_PATTERN = '[A-Za-z0-9](?:[A-Za-z0-9 .\/\-]{0,18}[A-Za-z0-9])';

    private ?string $vatPrefix;

    /**
     * @param string|null $countryCode ISO 3166-1 alpha-2, null when the country is not known
     */
    public function __construct(?string $countryCode = null)
    {
        $this->vatPrefix = self::VAT_PREFIXES[strtoupper((string) $countryCode)] ?? null;
    }

    public function isValid(BusinessIdType $type, string $value): bool
    {
        $pattern = $type === BusinessIdType::VatId && $this->vatPrefix !== null
            ? $this->vatPrefix . '[A-Z0-9]{2,12}'
            : self::LOOSE_PATTERN;

        return preg_match('/\A(?:' . $pattern . ')\z/', $value) === 1;
    }

    public function pattern(BusinessIdType $type): string
    {
        if ($type !== BusinessIdType::VatId || $this->vatPrefix === null) {
            return self::LOOSE_PATTERN;
        }

        // Lower case is fine in the browser: the server turns it to upper case.
        $prefix = '';

        foreach (str_split($this->vatPrefix) as $letter) {
            $prefix .= '[' . $letter . strtolower($letter) . ']';
        }

        return $prefix . '[A-Za-z0-9]{2,12}';
    }

    public function example(BusinessIdType $type): string
    {
        return $type === BusinessIdType::VatId && $this->vatPrefix !== null ? $this->vatPrefix . '123456789' : '';
    }

    public function message(BusinessIdType $type): string
    {
        if ($type === BusinessIdType::VatId && $this->vatPrefix !== null) {
            return lang('Customers.validation.vat_id_prefixed', [$this->vatPrefix]);
        }

        return lang('Customers.validation.' . $type->value);
    }
}
