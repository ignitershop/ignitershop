<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use DOMDocument;
use DOMElement;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Contracts\EInvoiceExporterInterface;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Exceptions\InvoiceException;

/**
 * UBL 2.1 Invoice or CreditNote per Peppol BIS Billing 3.0 (EN 16931),
 * built from the document's snapshot only.
 *
 * Credit notes carry positive amounts in UBL (the document type says it
 * reverses), so the negated amounts and quantities of the snapshot are
 * turned back. Gross prices are not divisible into whole net cents per
 * piece, so a line whose net amount does not divide by its quantity uses
 * the whole net amount as the price with the quantity as the base
 * quantity: quantity × price / base quantity is then exactly the line
 * net amount (PEPPOL-EN16931-R120), and the item price is never negative
 * (BR-27). Element order follows the UBL 2.1 schema.
 */
class UblInvoiceExporter implements EInvoiceExporterInterface
{
    public const string CUSTOMIZATION_ID = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';
    public const string PROFILE_ID       = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';
    public const string NS_INVOICE       = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    public const string NS_CREDIT_NOTE   = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';
    public const string NS_CAC           = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    public const string NS_CBC           = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    private readonly InvoicesConfig $config;
    private DOMDocument $document;
    private string $currency = '';

    public function __construct(?InvoicesConfig $config = null)
    {
        $this->config = $config ?? config(InvoicesConfig::class);
    }

    public function extension(): string
    {
        return 'xml';
    }

    public function export(Invoice $invoice): string
    {
        $data = $invoice->data;

        if (! $invoice->sellerIsVatPayer()) {
            throw InvoiceException::forNotVatPayer($invoice->number);
        }

        $credit                       = $invoice->isCreditNote();
        $sign                         = $credit ? -1 : 1;
        $this->currency               = self::text($data, 'currency', currency_code());
        $this->document               = new DOMDocument('1.0', 'UTF-8');
        $this->document->formatOutput = true;

        $root = $this->document->createElementNS($credit ? self::NS_CREDIT_NOTE : self::NS_INVOICE, $credit ? 'CreditNote' : 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::NS_CBC);
        $this->document->appendChild($root);

        $payment = self::section($data, 'payment');
        $order   = self::section($data, 'order');
        $totals  = self::section($data, 'totals');

        $this->cbc($root, 'CustomizationID', self::CUSTOMIZATION_ID);
        $this->cbc($root, 'ProfileID', self::PROFILE_ID);
        $this->cbc($root, 'ID', $invoice->number);
        $this->cbc($root, 'IssueDate', self::text($data, 'issue_date'));

        if ($credit) {
            $this->cbc($root, 'TaxPointDate', self::text($data, 'tax_point_date'));
            $this->cbc($root, 'CreditNoteTypeCode', self::text($data, 'type_code', '381'));
            $this->optional($root, 'Note', self::text($data, 'reason'));
        } else {
            $this->cbc($root, 'DueDate', self::text($data, 'due_date'));
            $this->cbc($root, 'InvoiceTypeCode', self::text($data, 'type_code', '380'));
            $this->cbc($root, 'TaxPointDate', self::text($data, 'tax_point_date'));
        }

        $this->cbc($root, 'DocumentCurrencyCode', $this->currency);
        $this->cbc($root, 'BuyerReference', self::text($order, 'number'));
        $this->cbc($this->cac($root, 'OrderReference'), 'ID', self::text($order, 'number'));

        $preceding = self::section($data, 'preceding_invoice');

        if ($credit && $preceding !== []) {
            $reference = $this->cac($this->cac($root, 'BillingReference'), 'InvoiceDocumentReference');
            $this->cbc($reference, 'ID', self::text($preceding, 'number'));
            $this->optional($reference, 'IssueDate', self::text($preceding, 'issue_date'));
        }

        $this->party($this->cac($root, 'AccountingSupplierParty'), self::section($data, 'seller'), true);
        $this->party($this->cac($root, 'AccountingCustomerParty'), self::section($data, 'buyer'), false);
        $this->paymentMeans($root, $payment, $credit ? self::text($data, 'due_date') : '');
        $this->taxTotal($root, $data, $sign);

        $monetary = $this->cac($root, 'LegalMonetaryTotal');
        $this->amount($monetary, 'LineExtensionAmount', $sign * (int) ($totals['net'] ?? 0));
        $this->amount($monetary, 'TaxExclusiveAmount', $sign * (int) ($totals['net'] ?? 0));
        $this->amount($monetary, 'TaxInclusiveAmount', $sign * (int) ($totals['gross'] ?? 0));

        if ((int) ($totals['prepaid'] ?? 0) !== 0) {
            $this->amount($monetary, 'PrepaidAmount', $sign * (int) $totals['prepaid']);
        }

        $this->amount($monetary, 'PayableAmount', $sign * (int) ($totals['payable'] ?? 0));

        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            $this->line($root, (array) $line, $sign, $credit);
        }

        return (string) $this->document->saveXML();
    }

    /**
     * @param array<string, mixed> $party
     */
    private function party(DOMElement $parent, array $party, bool $isSeller): void
    {
        $element  = $this->cac($parent, 'Party');
        $vatId    = self::text($party, 'vat_id');
        $taxId    = self::text($party, 'tax_id');
        $company  = self::text($party, 'company');
        $name     = $company !== '' ? $company : self::text($party, 'name');
        $endpoint = $vatId !== '' ? $vatId : ($taxId !== '' ? $taxId : self::text($party, 'company_id'));

        if ($endpoint !== '' && $this->config->endpointScheme !== '') {
            $this->cbc($element, 'EndpointID', $endpoint)->setAttribute('schemeID', $this->config->endpointScheme);
        }

        if (! $isSeller && $taxId !== '') {
            $this->cbc($this->cac($element, 'PartyIdentification'), 'ID', $taxId);
        }

        $this->cbc($this->cac($element, 'PartyName'), 'Name', $name);

        $address = $this->cac($element, 'PostalAddress');
        $this->optional($address, 'StreetName', self::text($party, 'street'));
        $this->optional($address, 'CityName', self::text($party, 'city'));
        $this->optional($address, 'PostalZone', self::text($party, 'zip'));
        $this->cbc($this->cac($address, 'Country'), 'IdentificationCode', self::text($party, 'country_code'));

        if ($vatId !== '') {
            $this->taxScheme($element, $vatId, 'VAT');
        }

        // BT-32, the seller's tax registration; the buyer has none in EN 16931.
        if ($isSeller && $taxId !== '') {
            $this->taxScheme($element, $taxId, 'TAX');
        }

        $legal = $this->cac($element, 'PartyLegalEntity');
        $this->cbc($legal, 'RegistrationName', $name);
        $this->optional($legal, 'CompanyID', self::text($party, 'company_id'));

        $phone = self::text($party, 'phone');
        $email = self::text($party, 'email');

        if ($phone !== '' || $email !== '') {
            $contact = $this->cac($element, 'Contact');
            $this->optional($contact, 'Telephone', $phone);
            $this->optional($contact, 'ElectronicMail', $email);
        }
    }

    private function taxScheme(DOMElement $party, string $companyId, string $scheme): void
    {
        $element = $this->cac($party, 'PartyTaxScheme');
        $this->cbc($element, 'CompanyID', $companyId);
        $this->cbc($this->cac($element, 'TaxScheme'), 'ID', $scheme);
    }

    /**
     * @param array<string, mixed> $payment
     */
    private function paymentMeans(DOMElement $root, array $payment, string $dueDate): void
    {
        $element = $this->cac($root, 'PaymentMeans');
        $this->cbc($element, 'PaymentMeansCode', self::text($payment, 'means_code', InvoiceSnapshot::MEANS_OTHER));
        $this->optional($element, 'PaymentDueDate', $dueDate);
        $this->optional($element, 'PaymentID', self::text($payment, 'reference'));

        $iban = str_replace(' ', '', self::text($payment, 'iban'));

        if ($iban !== '') {
            $account = $this->cac($element, 'PayeeFinancialAccount');
            $this->cbc($account, 'ID', $iban);

            $bic = self::text($payment, 'bic');

            if ($bic !== '') {
                $this->cbc($this->cac($account, 'FinancialInstitutionBranch'), 'ID', $bic);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function taxTotal(DOMElement $root, array $data, int $sign): void
    {
        $totals  = self::section($data, 'totals');
        $element = $this->cac($root, 'TaxTotal');
        $this->amount($element, 'TaxAmount', $sign * (int) ($totals['vat'] ?? 0));

        foreach (is_array($data['vat_breakdown'] ?? null) ? $data['vat_breakdown'] : [] as $row) {
            $row      = (array) $row;
            $subtotal = $this->cac($element, 'TaxSubtotal');
            $this->amount($subtotal, 'TaxableAmount', $sign * (int) ($row['taxable'] ?? 0));
            $this->amount($subtotal, 'TaxAmount', $sign * (int) ($row['vat'] ?? 0));
            $this->category($subtotal, 'TaxCategory', self::text($row, 'category', 'S'), self::text($row, 'rate'));
        }
    }

    /**
     * @param array<string, mixed> $line
     */
    private function line(DOMElement $root, array $line, int $sign, bool $credit): void
    {
        $quantity = $sign * (int) ($line['quantity'] ?? 0);
        $net      = $sign * (int) ($line['net'] ?? 0);
        $unitCode = self::text($line, 'unit_code', InvoiceSnapshot::UNIT_CODE);
        $element  = $this->cac($root, $credit ? 'CreditNoteLine' : 'InvoiceLine');

        $this->cbc($element, 'ID', self::text($line, 'id'));
        $this->cbc($element, $credit ? 'CreditedQuantity' : 'InvoicedQuantity', (string) $quantity)->setAttribute('unitCode', $unitCode);
        $this->amount($element, 'LineExtensionAmount', $net);

        $item = $this->cac($element, 'Item');
        $this->cbc($item, 'Name', self::text($line, 'name'));
        $sku = self::text($line, 'sku');

        if ($sku !== '') {
            $this->cbc($this->cac($item, 'SellersItemIdentification'), 'ID', $sku);
        }

        $this->category($item, 'ClassifiedTaxCategory', self::text($line, 'vat_category', 'S'), self::text($line, 'vat_rate'));

        $price         = $this->cac($element, 'Price');
        $absQuantity   = abs($quantity);
        $absNet        = abs($net);
        $wholeUnitCent = $absQuantity === 0 || $absNet % $absQuantity === 0;

        $this->amount($price, 'PriceAmount', $wholeUnitCent ? ($absQuantity === 0 ? 0 : intdiv($absNet, $absQuantity)) : $absNet);

        if (! $wholeUnitCent) {
            $this->cbc($price, 'BaseQuantity', (string) $absQuantity)->setAttribute('unitCode', $unitCode);
        }
    }

    private function category(DOMElement $parent, string $name, string $category, string $rate): void
    {
        $element = $this->cac($parent, $name);
        $this->cbc($element, 'ID', $category);
        $this->cbc($element, 'Percent', $rate === '' ? '0' : $rate);
        $this->cbc($this->cac($element, 'TaxScheme'), 'ID', 'VAT');
    }

    private function amount(DOMElement $parent, string $name, int $cents): void
    {
        $this->cbc($parent, $name, self::decimal($cents))->setAttribute('currencyID', $this->currency);
    }

    private function cac(DOMElement $parent, string $name): DOMElement
    {
        $element = $this->document->createElementNS(self::NS_CAC, 'cac:' . $name);
        $parent->appendChild($element);

        return $element;
    }

    private function cbc(DOMElement $parent, string $name, string $value): DOMElement
    {
        $element = $this->document->createElementNS(self::NS_CBC, 'cbc:' . $name);
        $element->appendChild($this->document->createTextNode($value));
        $parent->appendChild($element);

        return $element;
    }

    private function optional(DOMElement $parent, string $name, string $value): void
    {
        if ($value !== '') {
            $this->cbc($parent, $name, $value);
        }
    }

    /**
     * Cents as a decimal amount: 1290 => "12.90", -5 => "-0.05".
     */
    private static function decimal(int $cents): string
    {
        $sign     = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function section(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function text(array $values, string $key, string $default = ''): string
    {
        $value = $values[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? trim((string) $value) : $default;
    }
}
