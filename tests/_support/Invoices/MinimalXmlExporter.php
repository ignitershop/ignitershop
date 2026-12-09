<?php

declare(strict_types=1);

namespace Tests\Support\Invoices;

use IgniterShop\Invoices\Contracts\EInvoiceExporterInterface;
use IgniterShop\Invoices\Entities\Invoice;
use Override;

/**
 * An e-invoice exporter an installation could register instead of UBL,
 * for another XML syntax: one element with the number.
 */
class MinimalXmlExporter implements EInvoiceExporterInterface
{
    #[Override]
    public function export(Invoice $invoice): string
    {
        return '<Invoice>' . $invoice->number . '</Invoice>';
    }

    #[Override]
    public function extension(): string
    {
        return 'xml';
    }
}
