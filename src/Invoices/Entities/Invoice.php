<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Invoices\Enums\EInvoiceStatus;
use IgniterShop\Invoices\Enums\InvoiceType;

/**
 * An issued invoice or credit note. Everything a document shows comes
 * from `data`, the snapshot taken at issue time (see InvoiceSnapshot),
 * never from the order or the settings as they are now.
 *
 * @property Time|null            $created_at
 * @property array<string, mixed> $data
 * @property string               $due_date              Y-m-d
 * @property string|null          $einvoice_reference
 * @property bool                 $einvoice_required
 * @property string               $einvoice_status
 * @property int                  $id
 * @property Time                 $issued_at
 * @property string               $number
 * @property int                  $order_id
 * @property string|null          $pdf_path
 * @property int|null             $references_invoice_id
 * @property string               $taxable_supply_date   Y-m-d
 * @property int                  $total_gross
 * @property string               $type
 * @property Time|null            $updated_at
 * @property string|null          $xml_path
 */
class Invoice extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'                    => 'int',
        'order_id'              => 'int',
        'references_invoice_id' => '?int',
        'total_gross'           => 'int',
        'data'                  => 'json-array',
        'einvoice_required'     => 'bool',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['issued_at', 'created_at', 'updated_at'];

    public function type(): InvoiceType
    {
        return InvoiceType::from($this->type);
    }

    public function isCreditNote(): bool
    {
        return $this->type() === InvoiceType::CreditNote;
    }

    public function einvoiceStatus(): EInvoiceStatus
    {
        return EInvoiceStatus::from($this->einvoice_status);
    }

    /**
     * The language the document is written in: the order's, else the
     * shop's default.
     */
    public function locale(): string
    {
        $locale = $this->data['locale'] ?? null;

        return is_string($locale) && $locale !== '' ? $locale : config('App')->defaultLocale;
    }

    /**
     * Whether the seller was a VAT payer when the document was issued.
     */
    public function sellerIsVatPayer(): bool
    {
        return ($this->data['seller_vat_payer'] ?? false) === true;
    }

    /**
     * File name offered for download, e.g. INV2026000001.pdf.
     */
    public function fileName(string $extension = 'pdf'): string
    {
        return $this->number . '.' . $extension;
    }
}
