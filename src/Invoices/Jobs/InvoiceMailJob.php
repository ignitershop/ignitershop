<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Jobs;

use CodeIgniter\Queue\BaseJob;
use CodeIgniter\Queue\Interfaces\JobInterface;
use IgniterShop\Invoices\Libraries\InvoiceMailer;
use RuntimeException;

/**
 * Sends one invoice or credit note e-mail with the PDF. Payload:
 * {invoice_id}. Registered as `invoice-mail` in the domain Registrar.
 *
 * @internal
 */
final class InvoiceMailJob extends BaseJob implements JobInterface
{
    protected int $tries      = 3;
    protected int $retryAfter = 300;

    public function process(): void
    {
        $invoiceId = (int) ($this->data['invoice_id'] ?? 0);

        if ($invoiceId < 1) {
            throw new RuntimeException('InvoiceMailJob: missing invoice_id.');
        }

        (new InvoiceMailer())->send($invoiceId);
    }
}
