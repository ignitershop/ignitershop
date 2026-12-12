<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;
use IgniterShop\Core\Libraries\ShopCurrency;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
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
final readonly class InvoicePdf
{
    private const int MAX_LOGO_BYTES = 1_048_576;

    /**
     * @param string $fontDir where dompdf keeps its font cache and the registered fonts
     */
    public function __construct(private string $fontDir = WRITEPATH . 'cache/dompdf')
    {
    }

    /**
     * The HTML the PDF is rendered from.
     *
     * @param array<string, mixed>|null $theme `Config\Invoices::pdfTheme()`, read when null
     */
    public function html(Invoice $invoice, ?array $theme = null): string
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
                'theme'    => $theme ?? config(InvoicesConfig::class)->pdfTheme(),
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
     * The invoice logo (`Config\Invoices::$pdfLogo`, else the e-mail logo
     * `Config\Mail::$emailLogo`) as a data URI when it is a path on this
     * site (`/img/mail.png`) to a file under public/, since dompdf runs
     * without remote access. The storefront logo is not used:
     * it is made for a dark band and is often white. Null for an address,
     * a missing, oversized (over 1 MB) or linked-out file, and for a raster
     * image without ext-gd: the invoice then shows the supplier's name.
     */
    public function logo(): ?string
    {
        $logo = (string) config(InvoicesConfig::class)->pdfTheme()['logoPath'];

        if ($logo === '' || ! str_starts_with($logo, '/') || str_starts_with($logo, '//')) {
            return null;
        }

        $extension = strtolower(pathinfo($logo, PATHINFO_EXTENSION));
        $type      = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'][$extension] ?? null;
        $public    = realpath(FCPATH);
        $file      = realpath(FCPATH . ltrim($logo, '/'));

        if ($type === null || ($extension !== 'svg' && ! QrImage::canRenderPng())
                           || $public === false || $file === false
                           || ! str_starts_with($file, rtrim($public, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                           || ! is_file($file) || (int) filesize($file) > self::MAX_LOGO_BYTES) {
            return null;
        }

        $bytes = file_get_contents($file);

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
    public function render(Invoice $invoice, bool $compress = true): string
    {
        $fonts = $this->fontDir;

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

        $config = config(InvoicesConfig::class);
        $theme  = $config->pdfTheme();
        $files  = $this->fontFiles($config->pdfFontFiles);

        $dompdf = new Dompdf($options);

        // dompdf reads local files only from inside its chroot: widen it for
        // the font files, and put it back before any markup is loaded
        $chroot = $options->getChroot();
        $options->setChroot(array_values(array_unique([...(array) $chroot, ...array_map(dirname(...), array_column($files, 'path'))])));

        foreach ($files as $file) {
            $dompdf->getFontMetrics()->registerFont(['family' => $file['family'], 'weight' => $file['weight'], 'style' => $file['style']], $file['path']);
        }

        $options->setChroot($chroot);

        $dompdf->loadHtml($this->html($invoice, $theme), 'UTF-8');
        $dompdf->addInfo('Title', $invoice->number);
        $dompdf->render();
        $this->pageNumbers($dompdf, $invoice, (string) $theme['pdfFont'], (string) $theme['muted']);

        $output = $dompdf->output(['compress' => $compress ? 1 : 0]);

        if ($output === null || $output === '') {
            throw new RuntimeException('Invoice ' . $invoice->number . ': dompdf rendered nothing.');
        }

        return $output;
    }

    /**
     * "Page 1 of 4" at the bottom right of every page. dompdf cannot fill
     * `counter(pages)` in a fixed element, so it is drawn on the canvas once
     * the page count is known.
     */
    private function pageNumbers(Dompdf $dompdf, Invoice $invoice, string $family, string $color): void
    {
        $canvas  = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font    = $metrics->getFont($family) ?? $metrics->getFont('DejaVu Sans');
        $text    = lang('Invoices.pdf.page', ['{PAGE_NUM}', '{PAGE_COUNT}'], $invoice->locale());
        $size    = 8.0;
        $width   = $metrics->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '88', $text), $font, $size);
        $hex     = ltrim($color, '#');
        $hex     = strlen($hex) === 3 ? preg_replace('/(.)/', '$1$1', $hex) : $hex;
        $rgb     = array_map(static fn (string $part): float => hexdec($part) / 255, str_split((string) $hex, 2));

        $canvas->page_text($canvas->get_width() - 40 - $width, $canvas->get_height() - 30, $text, $font, $size, $rgb);
    }

    /**
     * The configured font files that exist, with a normalised style.
     *
     * @param array<int, array<string, mixed>> $files
     *
     * @return list<array{family: string, weight: string, style: string, path: string}>
     */
    private function fontFiles(array $files): array
    {
        $valid = [];

        foreach ($files as $file) {
            $path   = is_string($file['path'] ?? null) ? realpath($file['path']) : false;
            $family = is_string($file['family'] ?? null) ? trim($file['family']) : '';

            if ($path === false || ! is_file($path) || InvoicesConfig::fontFamily($family, '') === ''
                                || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['ttf', 'otf', 'woff'], true)
                                || $this->isBroadDirectory(dirname($path))) {
                continue;
            }

            $valid[] = [
                'family' => $family,
                'weight' => ($file['weight'] ?? 'normal') === 'bold' ? 'bold' : 'normal',
                'style'  => ($file['style'] ?? 'normal') === 'italic' ? 'italic' : 'normal',
                'path'   => $path,
            ];
        }

        return $valid;
    }

    /**
     * Whether a font may not be registered from this directory: it would
     * widen dompdf's file access to the whole disk, the application or the
     * writable folder. The directory itself is meant, not its subfolders.
     */
    private function isBroadDirectory(string $dir): bool
    {
        $normalize = static fn (string $path): string => rtrim($path, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;

        return array_any([DIRECTORY_SEPARATOR, ROOTPATH, WRITEPATH], static fn ($root) => $normalize($dir) === $normalize((string) realpath($root)));
    }
}
