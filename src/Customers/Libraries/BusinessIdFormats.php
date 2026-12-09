<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Libraries;

use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Contracts\BusinessIdFormatInterface;
use IgniterShop\Customers\Enums\BusinessIdType;
use InvalidArgumentException;

/**
 * Finds the format of the business identifiers for a country: the one
 * registered in Config\Customers::$businessIdFormats, otherwise the generic
 * format.
 *
 * @internal
 */
final readonly class BusinessIdFormats
{
    private CustomersConfig $config;

    public function __construct(?CustomersConfig $config = null)
    {
        $this->config = $config ?? config(CustomersConfig::class);
    }

    /**
     * @param string|null $countryCode ISO 3166-1 alpha-2 in any case; null or anything else is an unknown country
     */
    public function for(?string $countryCode): BusinessIdFormatInterface
    {
        $countryCode = self::normalise($countryCode);
        $class       = $countryCode === null ? null : ($this->config->businessIdFormats[$countryCode] ?? null);

        if ($class === null) {
            return new GenericBusinessIdFormat($countryCode);
        }

        if (! is_a($class, BusinessIdFormatInterface::class, true)) {
            throw new InvalidArgumentException($class . ' must implement ' . BusinessIdFormatInterface::class . '.');
        }

        return new $class();
    }

    /**
     * What a form needs to know about the three fields in one country.
     *
     * @return array<string, array{pattern: string|null, example: string, message: string}> keyed by the field (company_id, tax_id, vat_id)
     */
    public function describe(?string $countryCode): array
    {
        $format = $this->for($countryCode);
        $fields = [];

        foreach (BusinessIdType::cases() as $type) {
            $fields[$type->value] = [
                'pattern' => $format->pattern($type),
                'example' => $format->example($type),
                'message' => $format->message($type),
            ];
        }

        return $fields;
    }

    /**
     * The placeholders of the three fields in one country.
     *
     * @return array<string, string> field => example, '' for none
     */
    public function examples(?string $countryCode): array
    {
        return array_map(static fn (array $field): string => $field['example'], $this->describe($countryCode));
    }

    private static function normalise(?string $countryCode): ?string
    {
        $countryCode = strtoupper(trim((string) $countryCode));

        return preg_match('/\A[A-Z]{2}\z/', $countryCode) === 1 ? $countryCode : null;
    }
}
