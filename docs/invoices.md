# Invoices

The `Invoices` domain issues an invoice when an order is paid (or shipped, for cash on delivery) and a credit note when it is refunded. Each document gets a number from its own unbroken series, a snapshot of the seller, the buyer and the lines, a PDF and, where required, an e-invoice XML. The shop e-mails the PDF to the customer, and staff find every document under **Invoices** in the admin (`orders.manage`).

Settings are in `IgniterShop\Invoices\Config\Invoices` (`.env` prefix `invoices.`); the class documents each one.

## Extension points

A package that does something with issued documents, such as an integration with an invoicing or accounting service, plugs in without the platform knowing it. The KROS Fakturácia integration of the Slovak [country pack](country-packs.md) uses all four; it is documented with the pack (`docs/kros.md` in `ignitershop/country-sk`).

### The `invoice.issued` event

Fired once for every invoice and credit note, after it is stored and numbered, with the `Invoice` entity:

```php
// Config/Events.php of the package
Events::on('invoice.issued', static function (Invoice $invoice): void {
    // queue a push to the outside system; never call it inline
});
```

Read the document from its snapshot (`$invoice->data`), not from live orders or settings: the snapshot is what was issued. Do slow work in a queue job, registered from the package's Registrar (`Queue()`: `jobHandlers`).

### Who e-mails the document: `customerMail`

`Invoices::$customerMail` (default `true`) is whether the shop itself e-mails issued documents to the customer. When an outside system sends them, the package turns it off from its Registrar, so the customer gets one e-mail, not two:

```php
public static function Invoices(): array
{
    return config(MyService::class)->enabled ? ['customerMail' => false] : [];
}
```

The PDF is still generated and downloadable in the admin and in the customer's account.

### The look of the PDF

The PDF takes its colours from the e-mail theme (`Config\Mail::emailTheme()`), so a shop that styled its e-mails gets matching invoices: the text, muted and border colours, the card colour for the payment box, and the accent only for the rules. The logo is the e-mail logo, `Mail::$emailLogo`, when it is a path on this site (`/img/mail.png`) to a PNG, JPEG, WebP or SVG file under `public/` of up to 1 MB; it is embedded in the file, scaled to fit the width of `Mail::$emailLogoWidth` and 60 px in height without distorting it. The storefront logo is not used, as it is made for a dark band and is often white. Without such a logo (an address, a missing file, or a raster image on a server without ext-gd) the supplier's name stands in its place. The default font is DejaVu Sans, which covers Slovak diacritics. The header (logo or supplier name, title, order number) repeats on every page, in a top margin of 118 pt, and an item's personalisation is printed in muted type under its name. The PDF is rendered on first use and then stored, so a document whose PDF exists keeps its look; only one that has not been opened or mailed yet gets the current one, header included. To change the markup, override `Invoices\Views\Pdf\document` (see [themes](themes.md)).

`Config\Invoices` can set the PDF's own look; every value left empty follows the e-mail theme: `pdfLogo` (a path under `public/`) and `pdfLogoWidth`, `pdfAccentColor`, `pdfTextColor`, `pdfMutedColor`, `pdfBorderColor`, `pdfPanelColor` (hex colours), and `pdfFont` and `pdfHeadingFont` (one family name each). Font files are registered from `pdfFontFiles`, a list of `['family' => ..., 'weight' => 'normal'|'bold', 'style' => 'normal'|'italic', 'path' => <absolute path>]` (TTF, or OTF and WOFF 1 files with TrueType outlines; dompdf cannot read WOFF2 or CFF-based OpenType; a font file that sits directly in `/`, the application root or `writable/` is refused, put it in a subfolder). A family without a file falls back to DejaVu Sans. dompdf caches registered fonts in `writable/cache/dompdf`, so after changing a font file clear that directory. A shop sets them from its Registrar (`Invoices()`). The payment box holds the amount due and, for an unpaid bank transfer, the payment QR; the trade register line and the footer close the last page (in the page flow, so a long footer is never cut off), and "Page 1 of N" is printed bottom right on every page.

### Cards on the admin invoice detail: `detailCards`

`Invoices::$detailCards` lists classes that implement `IgniterShop\Invoices\Contracts\InvoiceDetailCardInterface`. Each renders one card in the side column of the invoice detail, below the platform's own:

```php
class MyInvoiceCard implements InvoiceDetailCardInterface
{
    public function render(Invoice $invoice): string
    {
        // '' when there is nothing to show for this document
        return view('Vendor\Package\Views\invoice_card', ['invoice' => $invoice], ['saveData' => false]);
    }
}

// Registrar of the package: a list is appended
public static function Invoices(): array
{
    return ['detailCards' => [MyInvoiceCard::class]];
}
```

- The page is guarded by `orders.manage`, so the card may show data of the invoice. Escape everything it prints.
- Actions the card offers (retry, open in the outside system) are the package's own routes under `admin/…`, with a `permission:` filter and, for forms, `csrf_field()`.
- A card that returns an empty string is left out.

### Webhooks: `CsrfExempt`

CSRF protection is global. A webhook of an outside system cannot send a token, so the package adds its path to the platform's list of exempt paths (`IgniterShop\Core\Config\CsrfExempt`) from its Registrar:

```php
public static function CsrfExempt(): array
{
    return ['paths' => ['myservice/webhook']];
}
```

An exempt route has to authenticate the caller itself: verify the provider's signature over the raw body in constant time, limit the body size and rate-limit by IP. Never exempt a path that a browser form posts to. This is the way for any domain or package, not only for invoices, because a domain Registrar must not return `globals` for `Filters`.

## E-invoices

`Invoices::$einvoiceTransport` names the class that delivers e-invoices (an implementation of `IgniterShop\Invoices\Contracts\EInvoiceTransportInterface`); the default sends nothing and leaves them pending. Whether a document needs an e-invoice at all is decided by `Invoices::$einvoiceRequirement`: see [E-invoices](e-invoices.md).
