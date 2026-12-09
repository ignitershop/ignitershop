<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Contracts;

use DateTimeInterface;

/**
 * Decides whether a document must also be issued as a structured e-invoice
 * (EN 16931). When and for whom that is mandatory is a matter of national
 * law, so the rule of a country comes from its country pack.
 *
 * Implementations must have a constructor without required arguments
 * (Invoices::$einvoiceRequirement holds the class name). The answer is
 * stored on the document when it is issued and never recalculated.
 */
interface EInvoiceRequirementInterface
{
    /**
     * @param array<string, mixed> $seller the seller of the document's snapshot (country_code, company_id, tax_id, vat_id, …)
     *                                     and `vat_payer`: whether the seller is a VAT payer (bool)
     * @param array<string, mixed> $buyer  the buyer of the snapshot (country_code, company, company_id, tax_id, vat_id, …)
     */
    public function isRequired(array $seller, array $buyer, DateTimeInterface $issueDate): bool;
}
