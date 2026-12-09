<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Contracts;

use IgniterShop\Invoices\Entities\Invoice;

/**
 * An extra card in the side column of the admin invoice detail, for a
 * package that does something with issued documents: an accounting system
 * shows where its copy stands, an archive its receipt, and so on.
 * Registered in `Config\Invoices::$detailCards` from the package's
 * Registrar.
 *
 * The page is guarded by the `orders.manage` permission, so a card needs
 * no check of its own to show data of the invoice. Actions it links to are
 * the package's own routes, with their own permission filter.
 */
interface InvoiceDetailCardInterface
{
    /**
     * The card as HTML, with everything escaped, or an empty string when
     * there is nothing to show for this document.
     */
    public function render(Invoice $invoice): string;
}
