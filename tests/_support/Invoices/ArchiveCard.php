<?php

declare(strict_types=1);

namespace Tests\Support\Invoices;

use IgniterShop\Invoices\Contracts\InvoiceDetailCardInterface;
use IgniterShop\Invoices\Entities\Invoice;
use Override;

/**
 * A card a package could add to the admin invoice detail: shows the
 * number of invoices, nothing for credit notes.
 */
class ArchiveCard implements InvoiceDetailCardInterface
{
    #[Override]
    public function render(Invoice $invoice): string
    {
        if ($invoice->isCreditNote()) {
            return '';
        }

        return '<div class="card mt-3" data-archive-card>' . esc($invoice->number) . '</div>';
    }
}
