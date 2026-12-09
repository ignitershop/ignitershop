<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use DateTimeInterface;
use IgniterShop\Invoices\Contracts\EInvoiceRequirementInterface;

/**
 * The default: no law asks for e-invoices, every document is a PDF only.
 */
class NoEInvoiceRequirement implements EInvoiceRequirementInterface
{
    public function isRequired(array $seller, array $buyer, DateTimeInterface $issueDate): bool
    {
        return false;
    }
}
