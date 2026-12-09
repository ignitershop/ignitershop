<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Enums;

/**
 * The three identifiers of a business the platform stores, by the name of
 * their column: the register number of the company, its tax number and its
 * VAT number. What they are called and how they look depends on the country
 * (BusinessIdFormatInterface).
 */
enum BusinessIdType: string
{
    case CompanyId = 'company_id';
    case TaxId     = 'tax_id';
    case VatId     = 'vat_id';
}
