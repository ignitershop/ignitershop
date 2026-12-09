# E-invoices

Besides the PDF, the `Invoices` domain can issue a document as a structured e-invoice: UBL 2.1 in the EN 16931 model with the Peppol BIS Billing 3.0 profile (`Libraries\UblInvoiceExporter`). Whether a document needs one is national law, so the core only asks; the answer comes from a driver.

## The obligation

```php
namespace IgniterShop\Invoices\EInvoice;

interface EInvoiceRequirementInterface
{
    public function isRequired(array $seller, array $buyer, DateTimeInterface $issueDate): bool;
}
```

- `$seller` and `$buyer` are the parties of the document's snapshot (`country_code`, `company_id`, `tax_id`, `vat_id`, …); `$seller` also has `vat_payer` (bool).
- `InvoiceService` asks once, when the document is issued, and stores the answer (`invoices.einvoice_required`, `einvoice_status`). A required document gets its XML stored next to the PDF and waits as `pending` for the transport (`Invoices::$einvoiceTransport`).
- The default, `NoEInvoiceRequirement`, never requires one.

A country pack registers its rule and the Peppol scheme of its identifiers from its Registrar; dates and thresholds of the law belong to the pack's own config:

```php
public static function Invoices(): array
{
    return [
        'einvoiceRequirement' => SlovakEInvoiceRequirement::class,
        'endpointScheme'      => '9950',
    ];
}
```

The class needs a constructor without required arguments.

## The document

- The currency is the document's own, else the shop's (`currency_code()`); nothing assumes the euro.
- `cbc:EndpointID` of both parties is the VAT id (else the tax id) with `schemeID` from `endpointScheme`. While the scheme is empty the element is left out, which is not valid for Peppol: set the scheme before sending anything to an access point.
- The XML is written by the class in `Invoices::$einvoiceExporter` (`EInvoiceExporterInterface`, default `UblInvoiceExporter`). An installation that needs another XML syntax registers its own exporter from its Registrar; its `extension()` must return `xml`, the only e-invoice file type the invoice storage accepts.

## Configuration

`IgniterShop\Invoices\Config\Invoices` (the keys of this page):

| Key | Default | Meaning |
|---|---|---|
| `einvoiceRequirement` | `NoEInvoiceRequirement::class` | class implementing `EInvoiceRequirementInterface` |
| `einvoiceExporter` | `UblInvoiceExporter::class` | class implementing `EInvoiceExporterInterface` that writes the XML |
| `endpointScheme` | `''` | Peppol EAS code of the parties' endpoint ids |
| `einvoiceTransport` | `NullEInvoiceTransport::class` | class that delivers pending e-invoices; the default sends nothing |
