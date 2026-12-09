<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Contracts;

use IgniterShop\Invoices\Entities\Invoice;

/**
 * Hands an e-invoice to a Peppol access point.
 * Implementations must have a constructor without required arguments
 * (Invoices::$einvoiceTransport holds the class name).
 */
interface EInvoiceTransportInterface
{
    /**
     * Sends the XML of the invoice.
     *
     * @return string|null the access point's reference when it was sent, null when nothing was sent
     */
    public function send(Invoice $invoice, string $xml): ?string;
}
