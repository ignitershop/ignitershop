<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Jobs\InvoiceMailJob;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceDocuments;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use RuntimeException;

/**
 * Sends an invoice or credit note to the customer with its PDF attached.
 * queue() pushes a job (InvoiceMailJob, registered as `invoice-mail`); the
 * queue worker calls send(), which renders the PDF when it is not stored
 * yet. The mail uses the Orders e-mail layout, in the order's language.
 *
 * @internal
 */
final class InvoiceMailer
{
    public const string JOB = 'invoice-mail';

    /**
     * @see InvoiceMailJob
     */
    public function queue(Invoice $invoice): bool
    {
        $result = service('queue')->push(config(InvoicesConfig::class)->mailQueue, self::JOB, [
            'invoice_id' => $invoice->id,
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Invoice {number}: could not queue the e-mail: {error}', [
                'number' => $invoice->number,
                'error'  => (string) $result->getError(),
            ]);
        }

        return $result->getStatus();
    }

    /**
     * Sends the mail now.
     *
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(int $invoiceId): void
    {
        $invoice = model(InvoiceModel::class, false)->find($invoiceId);
        $order   = $invoice instanceof Invoice ? model(OrderModel::class, false)->find($invoice->order_id) : null;

        if (! $invoice instanceof Invoice || ! $order instanceof Order) {
            log_message('warning', 'Invoice mail: invoice {id} does not exist.', ['id' => $invoiceId]);

            return;
        }

        $pdf      = (new InvoiceDocuments())->pdf($invoice);
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($invoice->locale());

        try {
            $email = service('email');
            $email->clear(true);
            $email->setTo($order->email)
                ->setSubject($this->subject($invoice))
                ->setMessage($this->render($invoice, $order))
                // A path without a MIME type: Email reads the file and takes the
                // type from the extension. With a MIME type it would treat the
                // first argument as the file contents.
                ->attach($pdf, 'attachment', $invoice->fileName());

            if (! $email->send(false)) {
                throw new RuntimeException('Invoice ' . $invoice->number . ': the e-mail was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    public function subject(Invoice $invoice): string
    {
        return lang('Invoices.mail.' . $invoice->type . '.subject', [$invoice->number], $invoice->locale());
    }

    /**
     * The HTML body, in the current language.
     */
    public function render(Invoice $invoice, Order $order): string
    {
        helper('money');

        $data   = $invoice->data;
        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];

        return view('IgniterShop\Invoices\Views\Email\document', [
            'invoice' => $invoice,
            'order'   => $order,
            'total'   => format_money((int) ($totals['gross'] ?? 0), $invoice->locale()),
            'link'    => (new OrderLinks())->signedUrl($order),
            'subject' => $this->subject($invoice),
            'locale'  => $invoice->locale(),
            'seller'  => self::seller($data),
        ], ['saveData' => false]);
    }

    /**
     * The seller of the snapshot in the shape the Orders e-mail layout
     * reads (the Seller settings keys). Empty values are left out.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    private static function seller(array $data): array
    {
        $snapshot = is_array($data['seller'] ?? null) ? $data['seller'] : [];
        $keys     = [
            'companyName' => 'name',
            'street'      => 'street',
            'zip'         => 'zip',
            'city'        => 'city',
            'countryCode' => 'country_code',
            'companyId'   => 'company_id',
            'taxId'       => 'tax_id',
            'vatId'       => 'vat_id',
            'email'       => 'email',
            'phone'       => 'phone',
        ];
        $seller = [];

        foreach ($keys as $layoutKey => $key) {
            $value = $snapshot[$key] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                $seller[$layoutKey] = trim((string) $value);
            }
        }

        return $seller;
    }
}
