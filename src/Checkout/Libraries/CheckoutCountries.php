<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Libraries;

use Collator;
use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Customers\Validation\CustomerRules;
use IgniterShop\Settings\Services\SellerSettings;
use Locale;

/**
 * The countries the address forms offer and the one they preselect.
 *
 * The shop's home country is the seller's country (Seller settings). Unless
 * Config\Checkout says otherwise, the forms offer that country only and
 * preselect it. A shop that has not filled in its seller details yet offers
 * every country and preselects none, so the customer has to choose.
 *
 * @internal
 */
final readonly class CheckoutCountries
{
    private CheckoutConfig $config;
    private string $homeCountry;

    /**
     * @param string|null $homeCountry ISO 3166-1 alpha-2; null reads the seller's country from the settings
     */
    public function __construct(?CheckoutConfig $config = null, ?string $homeCountry = null)
    {
        $this->config      = $config ?? config(CheckoutConfig::class);
        $this->homeCountry = self::code($homeCountry ?? SellerSettings::homeCountry());
    }

    /**
     * The offered countries (ISO 3166-1 alpha-2): Config\Checkout::$countries
     * in their order, else the home country, else every country.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        $codes = array_values(array_unique(array_filter(array_map(self::code(...), $this->config->countries), static fn (string $code): bool => $code !== '')));

        if ($codes !== []) {
            return $codes;
        }

        return $this->homeCountry !== '' ? [$this->homeCountry] : CustomerRules::COUNTRY_CODES;
    }

    /**
     * The country an empty form starts with: Config\Checkout::$defaultCountry,
     * else the home country when it is offered, else the only offered
     * country. '' when the customer has to choose.
     */
    public function default(): string
    {
        $configured = self::code($this->config->defaultCountry);

        if ($configured !== '') {
            return $configured;
        }

        $codes = $this->codes();

        if ($this->homeCountry !== '' && in_array($this->homeCountry, $codes, true)) {
            return $this->homeCountry;
        }

        return count($codes) === 1 ? $codes[0] : '';
    }

    /**
     * Options of a country select: code => name in the given language. The
     * configured order is kept; the full list is sorted by name. Countries
     * already on the form (`$selected`) stay selectable even when they are
     * not offered.
     *
     * @param list<string> $selected
     *
     * @return array<string, string>
     */
    public function options(string $locale, array $selected = []): array
    {
        $codes   = $this->codes();
        $options = [];

        foreach ($codes as $code) {
            $options[$code] = self::name($code, $locale);
        }

        if ($codes === CustomerRules::COUNTRY_CODES) {
            $collator = class_exists(Collator::class) ? new Collator($locale) : null;

            uasort($options, static fn (string $a, string $b): int => $collator instanceof Collator ? (int) $collator->compare($a, $b) : strcmp($a, $b));
        }

        foreach ($selected as $code) {
            $code = self::code($code);

            if ($code !== '' && ! isset($options[$code])) {
                $options[$code] = self::name($code, $locale);
            }
        }

        return $options;
    }

    /**
     * The name of a country in the given language (intl), its code when
     * intl does not know it.
     */
    public static function name(string $code, string $locale): string
    {
        $name = class_exists(Locale::class) ? (string) Locale::getDisplayRegion('-' . $code, $locale) : '';

        return $name !== '' && $name !== $code ? $name : $code;
    }

    private static function code(mixed $value): string
    {
        $code = is_string($value) ? strtoupper(trim($value)) : '';

        return preg_match('/\A[A-Z]{2}\z/', $code) === 1 ? $code : '';
    }
}
