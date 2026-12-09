<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use IgniterShop\Invoices\Contracts\EInvoiceTransportInterface;
use IgniterShop\Invoices\Entities\Invoice;

/**
 * No access point yet: sends nothing, so e-invoices stay pending with
 * their XML stored, ready to be sent once a provider is chosen.
 */
class NullEInvoiceTransport implements EInvoiceTransportInterface
{
    public function send(Invoice $invoice, string $xml): ?string
    {
        return null;
    }
}
