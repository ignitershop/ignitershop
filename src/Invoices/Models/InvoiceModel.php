<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Models;

use CodeIgniter\Model;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Enums\InvoiceType;
use IgniterShop\Invoices\Exceptions\InvoiceException;

/**
 * Invoices are written by InvoiceService. An issued invoice is never
 * edited: updates may only fill in the generated files and the e-invoice
 * delivery state, and nothing is ever deleted.
 */
class InvoiceModel extends Model
{
    /**
     * The only columns an update may touch.
     *
     * @var list<string>
     */
    public const array MUTABLE = ['pdf_path', 'xml_path', 'einvoice_status', 'einvoice_reference', 'updated_at'];

    protected $table          = 'invoices';
    protected $primaryKey     = 'id';
    protected $returnType     = Invoice::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'number',
        'type',
        'references_invoice_id',
        'issued_at',
        'taxable_supply_date',
        'due_date',
        'total_gross',
        'data',
        'pdf_path',
        'xml_path',
        'einvoice_required',
        'einvoice_status',
        'einvoice_reference',
    ];
    protected $beforeUpdate = ['refuseIssuedFields'];
    protected $beforeDelete = ['refuseDelete'];

    public function forOrder(int $orderId, InvoiceType $type = InvoiceType::Invoice): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->where('order_id', $orderId)->where('type', $type->value)->first();

        return $invoice;
    }

    /**
     * Every document of an order, invoice first.
     *
     * @return list<Invoice>
     */
    public function allForOrder(int $orderId): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $invoices;
    }

    public function creditNoteFor(int $invoiceId): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->where('references_invoice_id', $invoiceId)->first();

        return $invoice;
    }

    public function findByNumber(int $orderId, string $number): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->where('order_id', $orderId)->where('number', $number)->first();

        return $invoice;
    }

    /**
     * One page of documents for the admin list, newest first.
     *
     * @param array{type?: string, q?: string} $filters
     *
     * @return array{invoices: list<Invoice>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        if (($filters['type'] ?? '') !== '') {
            $this->where('invoices.type', $filters['type']);
        }

        $query = trim($filters['q'] ?? '');

        if ($query !== '') {
            $this->join('orders', 'orders.id = invoices.order_id')
                ->groupStart()
                ->like('invoices.number', $query, 'after')
                ->orLike('orders.number', $query, 'after')
                ->orLike('orders.email', mb_strtolower($query))
                ->groupEnd();
        }

        $this->select('invoices.*');
        $total = $this->countAllResults(false);

        /** @var list<Invoice> $invoices */
        $invoices = $this->orderBy('invoices.issued_at', 'DESC')
            ->orderBy('invoices.id', 'DESC')
            ->findAll($perPage, max(0, $page - 1) * $perPage);

        return ['invoices' => $invoices, 'total' => $total];
    }

    /**
     * @param array{data: array<string, mixed>} $event
     *
     * @return array{data: array<string, mixed>}
     *
     * @throws InvoiceException when an issued field would change
     */
    protected function refuseIssuedFields(array $event): array
    {
        if (array_diff(array_keys($event['data']), self::MUTABLE) !== []) {
            throw InvoiceException::forImmutable();
        }

        return $event;
    }

    /**
     * @param array<string, mixed> $event
     *
     * @throws InvoiceException always: invoices are kept
     */
    protected function refuseDelete(array $event): never
    {
        throw InvoiceException::forImmutable();
    }
}
