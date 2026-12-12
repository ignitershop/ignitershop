<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Invoices\Contracts\EInvoiceExporterInterface;
use IgniterShop\Invoices\Contracts\EInvoiceRequirementInterface;
use IgniterShop\Invoices\Contracts\EInvoiceTransportInterface;
use IgniterShop\Invoices\Contracts\InvoiceDetailCardInterface;
use IgniterShop\Invoices\Libraries\NoEInvoiceRequirement;
use IgniterShop\Invoices\Libraries\NullEInvoiceTransport;
use IgniterShop\Invoices\Libraries\UblInvoiceExporter;
use IgniterShop\Mail\Config\Mail;

class Invoices extends BaseConfig
{
    /**
     * Number prefixes per document type. Each type has its own unbroken
     * series per year (sequences `invoices` and `credit_notes`), separate
     * from the order numbers: INV2026000001, CN2026000001. Set them before
     * the first invoice; documents already issued keep their numbers.
     *
     * @var array{invoice: string, credit_note: string}
     */
    public array $numberPrefixes = [
        'invoice'     => 'INV',
        'credit_note' => 'CN',
    ];

    /**
     * Offline payment methods (codes) whose invoice is issued when the
     * order ships instead of when it is paid: the customer pays on
     * delivery. Every other method, and every online one, is invoiced once
     * the order is paid.
     *
     * @var list<string>
     */
    public array $issueOnShipment = ['cash_on_delivery'];

    /**
     * Payment methods (codes) whose unpaid invoices carry a payment QR
     * code with the payable amount, when a provider in
     * `Payments::$qrProviders` supports the payment. Empty turns the QR
     * off.
     *
     * @var list<string>
     */
    public array $paymentQrMethods = ['bank_transfer'];

    /**
     * Days until an invoice that is not paid yet is due (cash on
     * delivery). A paid invoice is due on its issue date.
     */
    public int $dueDays = 7;

    /**
     * Where the PDF and XML files are kept. Never under public/: they are
     * streamed through controllers after an authorization check.
     */
    public string $storagePath = WRITEPATH . 'invoices';

    /**
     * Queue the invoice e-mails are pushed to (the same worker as orders).
     */
    public string $mailQueue = 'emails';

    /**
     * Whether the shop e-mails issued documents to the customer with the
     * PDF. A package that hands the documents to an outside system which
     * e-mails them itself (an invoicing or accounting service) turns this
     * off from its Registrar, so the customer gets one e-mail, not two.
     * The PDF stays downloadable either way.
     */
    public bool $customerMail = true;

    /**
     * Extra cards in the side column of the admin invoice detail, in this
     * order. A package adds its own from its Registrar:
     *
     *     public static function Invoices(): array
     *     {
     *         return ['detailCards' => [MyInvoiceCard::class]];
     *     }
     *
     * @var list<class-string<InvoiceDetailCardInterface>>
     */
    public array $detailCards = [];

    /**
     * The look of the invoice PDF. Each colour and the logo default to the
     * e-mail theme (`Config\Mail`), so a shop that styled its e-mails gets
     * matching invoices; set one here to differ. Empty means "as in the
     * e-mails". Colours are hex (#rgb or #rrggbb), anything else is ignored.
     *
     * Path of the logo under public/ (`/img/invoice.png`, a raster image or
     * SVG up to 1 MB), embedded in the file. Empty: `Mail::$emailLogo`.
     */
    public string $pdfLogo = '';

    /**
     * Width of the logo in pixels. 0: `Mail::$emailLogoWidth`.
     */
    public int $pdfLogoWidth = 0;

    /**
     * Colour of the title, the headings' rules and the total.
     */
    public string $pdfAccentColor = '';

    public string $pdfTextColor   = '';
    public string $pdfMutedColor  = '';
    public string $pdfBorderColor = '';

    /**
     * Background of the payment box.
     */
    public string $pdfPanelColor = '';

    /**
     * Font family of the text and of the headings (one name, e.g. `PT Serif`).
     * A family that is neither a font file below nor bundled with dompdf
     * falls back to DejaVu Sans, which also covers Slovak diacritics. An
     * empty heading font is the text font.
     */
    public string $pdfFont = 'DejaVu Sans';

    public string $pdfHeadingFont = '';

    /**
     * Font files to register with dompdf, TTF, OTF or WOFF 1 (not WOFF2),
     * given by absolute path. A package adds its own from its Registrar:
     *
     *     ['family' => 'PT Serif', 'weight' => 'bold', 'style' => 'normal', 'path' => ROOTPATH . 'node_modules/...']
     *
     * `weight` is `normal` or `bold`, `style` is `normal` or `italic`.
     *
     * @var list<array{family: string, weight: string, style: string, path: string}>
     */
    public array $pdfFontFiles = [];

    /**
     * Invoices per page in the admin list.
     */
    public int $perPage = 25;

    /**
     * Decides whether a document must also be a structured e-invoice
     * (EN 16931, Peppol BIS Billing 3.0). That is national law, so the
     * default never asks for one and a country pack registers its rule.
     *
     * @var class-string<EInvoiceRequirementInterface>
     */
    public string $einvoiceRequirement = NoEInvoiceRequirement::class;

    /**
     * Turns a document's snapshot into the e-invoice file. The default
     * writes UBL 2.1 (Peppol BIS Billing 3.0); a country or a recipient
     * that needs another syntax registers its own exporter.
     *
     * @var class-string<EInvoiceExporterInterface>
     */
    public string $einvoiceExporter = UblInvoiceExporter::class;

    /**
     * Peppol electronic address scheme (EAS) of the endpoint ids, which
     * are the parties' VAT ids (or tax ids when they have none), e.g. 9930
     * for a German VAT number. It depends on the country, so there is no
     * default: while it is empty the e-invoice carries no EndpointID.
     */
    public string $endpointScheme = '';

    /**
     * Sends e-invoices to a Peppol access point. The null transport sends
     * nothing and leaves them pending.
     *
     * @var class-string<EInvoiceTransportInterface>
     */
    public string $einvoiceTransport = NullEInvoiceTransport::class;

    /**
     * The PDF's colours and fonts with the defaults of the e-mail theme
     * filled in and every value checked. It is `Mail::emailTheme()` with
     * the PDF's own colours and logo width on top, so a view override that
     * reads the e-mail keys (`button`, `card`, `text`, `muted`, `border`,
     * `font`, `headingFont`, `logo`, `logoWidth`, ...) keeps working: `button`
     * and `card` are deprecated aliases of `accent` and `panel`, and `font`,
     * `headingFont` and `logo` keep their e-mail meaning (a CSS stack, a URL).
     * The PDF's own values have their own keys: `accent`, `panel`,
     * `pdfFont`, `pdfHeadingFont` (family names) and `logoPath` (the path
     * under public/).
     *
     * @return array<string, mixed>
     */
    public function pdfTheme(): array
    {
        $mail   = config(Mail::class);
        $theme  = $mail->emailTheme();
        $hex    = static fn (string $value, string $default): string => preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $value) === 1 ? $value : $default;
        $text   = self::fontFamily($this->pdfFont, 'DejaVu Sans');
        $accent = $hex($this->pdfAccentColor, $mail->accentColor());
        $panel  = $hex($this->pdfPanelColor, $theme['card']);

        return array_merge($theme, [
            'text'           => $hex($this->pdfTextColor, $theme['text']),
            'muted'          => $hex($this->pdfMutedColor, $theme['muted']),
            'border'         => $hex($this->pdfBorderColor, $theme['border']),
            'logoWidth'      => $this->pdfLogoWidth > 0 ? max(24, min(600, $this->pdfLogoWidth)) : $theme['logoWidth'],
            'accent'         => $accent,
            'panel'          => $panel,
            'button'         => $accent,
            'card'           => $panel,
            'pdfFont'        => $text,
            'pdfHeadingFont' => self::fontFamily($this->pdfHeadingFont, $text),
            'logoPath'       => trim($this->pdfLogo) !== '' ? trim($this->pdfLogo) : trim($mail->emailLogo),
        ]);
    }

    /**
     * One font family name (letters, digits, spaces, hyphens, underscores),
     * else the default.
     */
    public static function fontFamily(string $value, string $default): string
    {
        return preg_match('/\A\w[\w -]{0,60}\z/', trim($value)) === 1 ? trim($value) : $default;
    }
}
