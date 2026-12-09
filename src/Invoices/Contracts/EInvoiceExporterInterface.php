<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Contracts;

use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Exceptions\InvoiceException;

/**
 * Turns a document's snapshot into a structured e-invoice.
 */
interface EInvoiceExporterInterface
{
    /**
     * @throws InvoiceException when the document cannot be an e-invoice
     */
    public function export(Invoice $invoice): string;

    /**
     * File extension of the export, e.g. "xml".
     */
    public function extension(): string;
}
