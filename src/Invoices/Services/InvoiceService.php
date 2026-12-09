<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use IgniterShop\Core\Services\RunsInTransaction;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Contracts\EInvoiceRequirementInterface;
use IgniterShop\Invoices\Contracts\EInvoiceTransportInterface;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Enums\EInvoiceStatus;
use IgniterShop\Invoices\Enums\InvoiceType;
use IgniterShop\Invoices\Exceptions\InvoiceException;
use IgniterShop\Invoices\Libraries\InvoiceMailer;
use IgniterShop\Invoices\Libraries\InvoiceSnapshot;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\Payment;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\PaymentModel;
use Throwable;

/**
 * Issues invoices and credit notes. Both are idempotent: an order gets
 * one invoice, an invoice one credit note; asking again returns the
 * existing document.
 *
 * Each runs in one transaction that locks the order row first, so two
 * requests for the same order wait in line and the second finds the
 * first's document; then it takes the next number of the type's series,
 * builds the snapshot and writes the row. After the commit it stores the
 * e-invoice XML (when one is required), hands it to the transport, queues
 * the e-mail with the PDF and fires `invoice.issued` (Invoice).
 *
 * When to issue is decided by IssuancePolicy (see Config/Events.php).
 *
 * @internal
 */
final readonly class InvoiceService
{
    use RunsInTransaction;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private InvoiceModel $invoices;
    private InvoiceNumberGenerator $numbers;
    private InvoiceSnapshot $snapshot;
    private EInvoiceRequirementInterface $requirement;
    private InvoiceDocuments $documents;
    private InvoiceMailer $mailer;
    private EInvoiceTransportInterface $transport;

    public function __construct(
        ?InvoiceNumberGenerator $numbers = null,
        ?InvoiceSnapshot $snapshot = null,
        ?EInvoiceRequirementInterface $requirement = null,
        ?InvoiceDocuments $documents = null,
        ?InvoiceMailer $mailer = null,
        ?EInvoiceTransportInterface $transport = null,
    ) {
        $this->db          = db_connect();
        $this->invoices    = model(InvoiceModel::class, false);
        $this->numbers     = $numbers ?? new InvoiceNumberGenerator($this->db);
        $this->snapshot    = $snapshot ?? new InvoiceSnapshot();
        $this->requirement = $requirement ?? self::configuredRequirement();
        $this->documents   = $documents ?? new InvoiceDocuments();
        $this->mailer      = $mailer ?? new InvoiceMailer();
        $this->transport   = $transport ?? self::configuredTransport();
    }

    /**
     * The order's invoice, issued now unless it already has one.
     *
     * @throws InvoiceException when the order is cancelled or its lines do not add up
     */
    public function issueForOrder(Order $order, ?Time $at = null): Invoice
    {
        $at ??= Time::now();
        $created = false;

        $invoiceId = $this->transaction($this->db, function () use ($order, $at, &$created): int {
            $this->lockOrder($order->id);

            $existing = $this->invoices->forOrder($order->id);

            if ($existing instanceof Invoice) {
                return $existing->id;
            }

            $order = $this->reloadOrder($order->id);

            if ($order->isCancelled()) {
                throw InvoiceException::forCancelledOrder($order->number);
            }

            $number = $this->numbers->next(InvoiceType::Invoice, $at);
            $data   = $this->snapshot->forOrder(
                $order,
                model(OrderItemModel::class, false)->forOrder($order->id),
                model(PaymentModel::class, false)->firstPayment($order->id),
                $number,
                $at,
                $order->isPaid(),
            );

            $created = true;

            return $this->insert($order->id, InvoiceType::Invoice, null, $number, $at, $data);
        });

        $invoice = $this->find($invoiceId);

        if ($created) {
            $this->afterIssue($invoice);
        }

        return $invoice;
    }

    /**
     * A credit note reversing the invoice in full, unless it already has
     * one. When the order was paid, the refund is also recorded in
     * `payments` (type refund, referencing the payment).
     *
     * @throws InvoiceException when the document is itself a credit note
     */
    public function creditNote(Invoice $invoice, ?string $reason = null, ?Time $at = null): Invoice
    {
        if ($invoice->isCreditNote()) {
            throw InvoiceException::forNotAnInvoice($invoice->number);
        }

        $at ??= Time::now();
        $created = false;

        $creditNoteId = $this->transaction($this->db, function () use ($invoice, $reason, $at, &$created): int {
            $this->lockOrder($invoice->order_id);

            $existing = $this->invoices->creditNoteFor($invoice->id);

            if ($existing instanceof Invoice) {
                return $existing->id;
            }

            $order  = $this->reloadOrder($invoice->order_id);
            $number = $this->numbers->next(InvoiceType::CreditNote, $at);
            $data   = $this->snapshot->creditNote($invoice, $number, $at, $reason);

            if (in_array($order->paymentStatus(), [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
                $this->recordRefund($order);
            }

            $created = true;

            return $this->insert($order->id, InvoiceType::CreditNote, $invoice->id, $number, $at, $data);
        });

        $creditNote = $this->find($creditNoteId);

        if ($created) {
            $this->afterIssue($creditNote);
        }

        return $creditNote;
    }

    /**
     * Writes the refund of the order's payment to `payments`, once: a
     * full refund of the order total, referencing the payment.
     */
    public function recordRefund(Order $order): Payment
    {
        return $this->transaction($this->db, static function () use ($order): Payment {
            $payments = model(PaymentModel::class, false);

            /** @var Payment|null $existing */
            $existing = $payments->where('order_id', $order->id)->where('type', Payment::TYPE_REFUND)->first();

            if ($existing instanceof Payment) {
                return $existing;
            }

            $parent = $payments->firstPayment($order->id);
            $id     = $payments->insert([
                'order_id'            => $order->id,
                'payment_method_code' => $parent->payment_method_code ?? $order->payment_method_code,
                'type'                => Payment::TYPE_REFUND,
                'parent_id'           => $parent?->id,
                'amount'              => $parent->amount ?? $order->total_gross,
                'status'              => PaymentStatus::Refunded->value,
            ]);

            if ($id === false) {
                throw InvoiceException::withErrors($payments->errors());
            }

            $refund = $payments->find($id);
            assert($refund instanceof Payment);

            return $refund;
        });
    }

    /**
     * Hands the stored e-invoice to the transport; with a reference back
     * it is marked sent.
     */
    public function transmit(Invoice $invoice): Invoice
    {
        $path = $this->documents->xml($invoice);

        if ($path === null || $invoice->einvoiceStatus() !== EInvoiceStatus::Pending) {
            return $invoice;
        }

        $reference = $this->transport->send($invoice, (string) file_get_contents($path));

        if ($reference !== null) {
            $this->invoices->update($invoice->id, [
                'einvoice_status'    => EInvoiceStatus::Sent->value,
                'einvoice_reference' => mb_substr($reference, 0, 191),
            ]);
            $invoice = $this->find($invoice->id);
        }

        return $invoice;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insert(int $orderId, InvoiceType $type, ?int $referencesId, string $number, Time $at, array $data): int
    {
        /** @var array<string, mixed> $buyer */
        $buyer = is_array($data['buyer'] ?? null) ? $data['buyer'] : [];

        /** @var array<string, mixed> $seller */
        $seller   = [...(is_array($data['seller'] ?? null) ? $data['seller'] : []), 'vat_payer' => ($data['seller_vat_payer'] ?? false) === true];
        $required = $this->requirement->isRequired($seller, $buyer, $at);
        $json     = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $id = $this->invoices->insert([
            'order_id'              => $orderId,
            'number'                => $number,
            'type'                  => $type->value,
            'references_invoice_id' => $referencesId,
            'issued_at'             => $at->toDateTimeString(),
            'taxable_supply_date'   => (string) $data['tax_point_date'],
            'due_date'              => (string) $data['due_date'],
            'total_gross'           => (int) ($data['totals']['gross'] ?? 0),
            'data'                  => $json,
            'einvoice_required'     => $required ? 1 : 0,
            'einvoice_status'       => ($required ? EInvoiceStatus::Pending : EInvoiceStatus::NotRequired)->value,
        ]);

        if ($id === false) {
            throw InvoiceException::withErrors($this->invoices->errors());
        }

        return (int) $id;
    }

    /**
     * The XML, the transport and the e-mail. A failure here is logged and
     * never undoes the issued document: the XML and the PDF can be made
     * again from the snapshot.
     */
    private function afterIssue(Invoice $invoice): void
    {
        if ($invoice->einvoice_required) {
            try {
                $invoice = $this->transmit($invoice);
            } catch (Throwable $e) {
                log_message('error', 'Invoice {number}: the e-invoice was not stored or sent: {message}', [
                    'number'  => $invoice->number,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if (config(InvoicesConfig::class)->customerMail) {
            $this->mailer->queue($invoice);
        }

        Events::trigger('invoice.issued', $invoice);
    }

    /**
     * Locks the order row until the commit.
     */
    private function lockOrder(int $orderId): void
    {
        $result = $this->db->query(
            'SELECT id FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable('orders')) . ' WHERE id = ? FOR UPDATE',
            [$orderId],
        );

        if (! $result instanceof BaseResult || $result->getRowArray() === null) {
            throw InvoiceException::withErrors(['order' => lang('Invoices.errors.orderNotFound')]);
        }
    }

    private function reloadOrder(int $orderId): Order
    {
        $order = model(OrderModel::class, false)->find($orderId);
        assert($order instanceof Order);

        return $order;
    }

    private function find(int $invoiceId): Invoice
    {
        $invoice = $this->invoices->find($invoiceId);
        assert($invoice instanceof Invoice);

        return $invoice;
    }

    private static function configuredRequirement(): EInvoiceRequirementInterface
    {
        $class = config(InvoicesConfig::class)->einvoiceRequirement;

        return new $class();
    }

    private static function configuredTransport(): EInvoiceTransportInterface
    {
        $class = config(InvoicesConfig::class)->einvoiceTransport;

        return new $class();
    }
}
