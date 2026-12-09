<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Services;

use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Contracts\EInvoiceExporterInterface;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Libraries\InvoicePdf;
use IgniterShop\Invoices\Libraries\InvoiceStorage;
use IgniterShop\Invoices\Models\InvoiceModel;

/**
 * The stored files of a document. The PDF is rendered on first use (the
 * e-mail job or a download) and kept; the e-invoice XML is written when
 * an invoice that needs one is issued. Both come from the snapshot, so
 * rendering again would give the same document.
 *
 * @internal
 */
final readonly class InvoiceDocuments
{
    private InvoiceStorage $storage;
    private InvoicePdf $pdf;
    private EInvoiceExporterInterface $exporter;
    private InvoiceModel $invoices;

    public function __construct(?InvoiceStorage $storage = null, ?InvoicePdf $pdf = null, ?EInvoiceExporterInterface $exporter = null)
    {
        $this->storage  = $storage ?? new InvoiceStorage();
        $this->pdf      = $pdf ?? new InvoicePdf();
        $this->exporter = $exporter ?? self::configuredExporter();
        $this->invoices = model(InvoiceModel::class, false);
    }

    /**
     * Absolute path of the PDF, rendered and stored first when missing.
     */
    public function pdf(Invoice $invoice): string
    {
        if (! $this->storage->exists($invoice->pdf_path)) {
            $path = $this->storage->relativePath($invoice, 'pdf');
            $this->storage->write($path, $this->pdf->render($invoice));
            $this->invoices->update($invoice->id, ['pdf_path' => $path]);
            $invoice->pdf_path = $path;
        }

        return $this->storage->absolutePath((string) $invoice->pdf_path);
    }

    /**
     * Absolute path of the e-invoice XML, exported and stored first when
     * missing; null when the document needs none.
     */
    public function xml(Invoice $invoice): ?string
    {
        if (! $invoice->einvoice_required) {
            return null;
        }

        if (! $this->storage->exists($invoice->xml_path)) {
            $path = $this->storage->relativePath($invoice, $this->exporter->extension());
            $this->storage->write($path, $this->exporter->export($invoice));
            $this->invoices->update($invoice->id, ['xml_path' => $path]);
            $invoice->xml_path = $path;
        }

        return $this->storage->absolutePath((string) $invoice->xml_path);
    }

    /**
     * The exporter in Invoices::$einvoiceExporter.
     */
    private static function configuredExporter(): EInvoiceExporterInterface
    {
        $class = config(InvoicesConfig::class)->einvoiceExporter;

        return new $class();
    }
}
