<?php

declare(strict_types=1);

namespace IgniterShop\Core\Contracts;

/**
 * The placeholders of a party's business ids (company, tax and VAT id) in
 * the format of a country.
 *
 * Customers owns the formats; Settings shows them on the seller form but
 * may not depend on Customers, so it asks through this interface:
 * Customers registers its implementation in
 * `IgniterShop\Settings\Config\SellerForm::$businessIdExamples` from its
 * Registrar.
 */
interface BusinessIdExamplesInterface
{
    /**
     * @param string|null $countryCode ISO 3166-1 alpha-2, null or anything else for an unknown country
     *
     * @return array{company_id: string, tax_id: string, vat_id: string} '' for no example
     */
    public function examples(?string $countryCode): array;
}
