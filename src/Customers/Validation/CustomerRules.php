<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Validation;

use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Enums\BusinessIdType;
use IgniterShop\Customers\Libraries\BusinessIdFormats;

/**
 * Validation rules for business ids and postal addresses. Both depend on
 * the country: the business ids on its BusinessIdFormatInterface, the
 * postal code on Config\Customers::$postalCodePatterns.
 *
 * The rules check the format only. Whether a company or VAT id really
 * exists is a question for the business register, not for a checkout form.
 *
 * @internal
 */
final class CustomerRules
{
    /**
     * Officially assigned ISO 3166-1 alpha-2 codes.
     */
    public const array COUNTRY_CODES = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ',
        'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS',
        'BT', 'BV', 'BW', 'BY', 'BZ', 'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN',
        'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE',
        'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK', 'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF',
        'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY', 'HK', 'HM',
        'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT', 'JE', 'JM',
        'JO', 'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC',
        'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK',
        'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA',
        'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG',
        'PH', 'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW',
        'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS',
        'ST', 'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO',
        'TR', 'TT', 'TV', 'TW', 'TZ', 'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI',
        'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
    ];

    /**
     * The postal code of a country without a pattern in
     * Config\Customers::$postalCodePatterns.
     */
    public const string ZIP_FALLBACK_PATTERN = '/\A[A-Za-z0-9](?:[A-Za-z0-9 \-]{0,8}[A-Za-z0-9])?\z/';

    /**
     * Company id in the format of the country named by another field, e.g.
     * `valid_company_id[billing_country_code]`. Without that field, or for
     * a country without a format of its own, the generic check applies.
     *
     * @param array<string, mixed> $data
     */
    public function valid_company_id(?string $str, string $countryField, array $data, ?string &$error = null): bool
    {
        return $this->businessId(BusinessIdType::CompanyId, $str, $countryField, $data, $error);
    }

    /**
     * Tax id, see valid_company_id.
     *
     * @param array<string, mixed> $data
     */
    public function valid_tax_id(?string $str, string $countryField, array $data, ?string &$error = null): bool
    {
        return $this->businessId(BusinessIdType::TaxId, $str, $countryField, $data, $error);
    }

    /**
     * VAT id, see valid_company_id.
     *
     * @param array<string, mixed> $data
     */
    public function valid_vat_id(?string $str, string $countryField, array $data, ?string &$error = null): bool
    {
        return $this->businessId(BusinessIdType::VatId, $str, $countryField, $data, $error);
    }

    /**
     * ISO 3166-1 alpha-2 country code, upper case.
     */
    public function valid_country_code(?string $str = null, ?string &$error = null): bool
    {
        if ($str !== null && in_array($str, self::COUNTRY_CODES, true)) {
            return true;
        }

        $error = $this->message('country_code');

        return false;
    }

    /**
     * Postal code in the format of the country named by another field, e.g.
     * `valid_zip[country_code]`. Without that field the loose check applies.
     *
     * @param array<string, mixed> $data
     */
    public function valid_zip(?string $str, string $countryField, array $data, ?string &$error = null): bool
    {
        $country  = $data[$countryField] ?? null;
        $patterns = config(CustomersConfig::class)->postalCodePatterns;
        $pattern  = is_string($country) && isset($patterns[$country])
            ? '/\A(?:' . $patterns[$country] . ')\z/'
            : self::ZIP_FALLBACK_PATTERN;

        return $this->matches($pattern, $str, 'zip', $error);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function businessId(BusinessIdType $type, ?string $str, string $countryField, array $data, ?string &$error): bool
    {
        $country = $data[$countryField] ?? null;
        $format  = (new BusinessIdFormats())->for(is_string($country) ? $country : null);

        if ($str !== null && $format->isValid($type, $str)) {
            return true;
        }

        $error = $format->message($type);

        return false;
    }

    private function matches(string $pattern, ?string $str, string $messageKey, ?string &$error): bool
    {
        if ($str !== null && preg_match($pattern, $str) === 1) {
            return true;
        }

        $error = $this->message($messageKey);

        return false;
    }

    private function message(string $key): string
    {
        $line = lang('Customers.validation.' . $key);

        return is_string($line) ? $line : 'Customers.validation.' . $key;
    }
}
