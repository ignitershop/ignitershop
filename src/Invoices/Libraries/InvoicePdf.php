<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;
use IgniterShop\Core\Libraries\ShopCurrency;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Payments\Data\PaymentQr;
use IgniterShop\Payments\Data\PaymentQrRequest;
use IgniterShop\Payments\Libraries\PaymentQrCodes;
use IgniterShop\Payments\Libraries\QrImage;
use RuntimeException;

/**
 * Renders a document to PDF with dompdf, from its snapshot only, in the
 * order's language. The HTML is plain and inline-styled; DejaVu Sans
 * (bundled with dompdf) covers Latin scripts with diacritics and the common currency signs.
 *
 * dompdf runs locked down: no remote resources, no PHP, no JavaScript.
 *
 * @internal
 */
final class InvoicePdf
{
    /**
     * The HTML the PDF is rendered from.
     */
    public function html(Invoice $invoice): string
    {
        helper(['money', 'format']);

        $locale   = $invoice->locale();
        $language = service('language');
        $previous = $language->getLocale();
        $language->setLocale($locale);

        try {
            // The PNG writer needs ext-gd; without it the invoice has no QR.
            $qr = QrImage::canRenderPng() ? $this->paymentQr($invoice) : null;

            return view('IgniterShop\Invoices\Views\Pdf\document', [
                'invoice'  => $invoice,
                'data'     => $invoice->data,
                'locale'   => $locale,
                'theme'    => config(Mail::class)->emailTheme(),
                'logo'     => $this->logo(),
                'vatPayer' => $invoice->sellerIsVatPayer(),
                'qr'       => $qr,
                'qrImage'  => $qr instanceof PaymentQr ? $this->qrImage($qr) : null,
            ], ['saveData' => false]);
        } finally {
            $language->setLocale($previous);
        }
    }

    /**
     * The shop's logo (Settings › Shop, a file under public/) as a data URI,
     * since dompdf runs without remote access. Null without a readable
     * logo: the invoice then shows the supplier's name instead.
     */
    public function logo(): ?string
    {
        $logo = ltrim(trim((string) setting('Shop.logo')), '/');
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'][strtolower(pathinfo($logo, PATHINFO_EXTENSION))] ?? null;

        if ($logo === '' || $type === null || str_contains($logo, '..') || ! is_file(FCPATH . $logo)) {
            return null;
        }

        $bytes = file_get_contents(FCPATH . $logo);

        return $bytes === false ? null : 'data:' . $type . ';base64,' . base64_encode($bytes);
    }

    /**
     * The payment QR code of an invoice still to be paid by bank transfer:
     * not a credit note, not paid, a method listed in
     * `Invoices::$paymentQrMethods`, an IBAN, an amount payable and a
     * provider in `Payments::$qrProviders` that supports them. Null
     * otherwise.
     */
    public function paymentQr(Invoice $invoice): ?PaymentQr
    {
        if ($invoice->isCreditNote()) {
            return null;
        }

        $data    = $invoice->data;
        $payment = is_array($data['payment'] ?? null) ? $data['payment'] : [];
        $totals  = is_array($data['totals'] ?? null) ? $data['totals'] : [];
        $seller  = is_array($data['seller'] ?? null) ? $data['seller'] : [];
        $string  = static fn (array $values, string $key): string => is_scalar($values[$key] ?? null) ? (string) $values[$key] : '';

        if (($payment['paid'] ?? false) !== false
            || ($payment['means_code'] ?? null) !== InvoiceSnapshot::MEANS_CREDIT_TRANSFER
            || ! in_array($string($payment, 'method_code'), config(InvoicesConfig::class)->paymentQrMethods, true)) {
            return null;
        }

        $currency = $string($data, 'currency');
        $locale   = $invoice->locale();

        return (new PaymentQrCodes())->for(new PaymentQrRequest(
            iban: $string($payment, 'iban'),
            amount: (int) ($totals['payable'] ?? 0),
            currency: $currency !== '' ? $currency : ShopCurrency::code(),
            bic: $string($payment, 'bic'),
            reference: $string($payment, 'reference'),
            beneficiary: $string($seller, 'name'),
            note: lang('Invoices.pdf.paymentQrNote', [$invoice->number], $locale),
        ), $locale);
    }

    /**
     * The QR as a PNG data URI for dompdf (no remote resources).
     */
    public function qrImage(PaymentQr $qr): string
    {
        return 'data:image/png;base64,' . base64_encode($qr->png(300));
    }

    /**
     * The PDF document.
     *
     * @throws RuntimeException when dompdf returns nothing
     */
    public function render(Invoice $invoice): string
    {
        $fonts = WRITEPATH . 'cache/dompdf';

        if (! is_dir($fonts)) {
            @mkdir($fonts, 0o750, true);
        }

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultPaperSize('a4');
        $options->setDefaultPaperOrientation('portrait');
        $options->setTempDir(sys_get_temp_dir());
        $options->setFontDir($fonts);
        $options->setFontCache($fonts);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($invoice), 'UTF-8');
        $dompdf->addInfo('Title', $invoice->number);
        $dompdf->render();

        $output = $dompdf->output();

        if ($output === null || $output === '') {
            throw new RuntimeException('Invoice ' . $invoice->number . ': dompdf rendered nothing.');
        }

        return $output;
    }
}
