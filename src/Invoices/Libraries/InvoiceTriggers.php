<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Enums\IssueTrigger;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use Throwable;

/**
 * Reacts to the order events (Config/Events.php):
 *
 *  - paid: issues the invoice when IssuancePolicy says so (prepaid);
 *  - shipped: issues the invoice when IssuancePolicy says so (cash on delivery);
 *  - refunded: issues the credit note of the invoice, which also records
 *    the refund; without an invoice only the refund is recorded.
 *
 * The status change has already been committed when the event fires, so a
 * failure is logged and never thrown at the admin; the invoice can be
 * issued by hand from the order detail.
 *
 * @internal
 */
final readonly class InvoiceTriggers
{
    private IssuancePolicy $policy;
    private InvoiceService $service;

    public function __construct(?IssuancePolicy $policy = null, ?InvoiceService $service = null)
    {
        $this->policy  = $policy ?? new IssuancePolicy();
        $this->service = $service ?? new InvoiceService();
    }

    public function statusChanged(Order $order, ?Status $to): void
    {
        if ($to === Status::Shipped) {
            $this->issueOn($order, IssueTrigger::Shipped);
        }
    }

    public function paymentStatusChanged(Order $order, ?PaymentStatus $to): void
    {
        if ($to === PaymentStatus::Paid) {
            $this->issueOn($order, IssueTrigger::Paid);
        } elseif ($to === PaymentStatus::Refunded) {
            $this->refund($order);
        }
    }

    private function issueOn(Order $order, IssueTrigger $trigger): void
    {
        if (! $this->policy->shouldIssue($order, $trigger)) {
            return;
        }

        try {
            $this->service->issueForOrder($order);
        } catch (Throwable $e) {
            log_message('error', 'Order {number}: the invoice was not issued: {message}', [
                'number'  => $order->number,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function refund(Order $order): void
    {
        try {
            $invoice = model(InvoiceModel::class, false)->forOrder($order->id);

            if ($invoice instanceof Invoice) {
                $this->service->creditNote($invoice);
            } else {
                $this->service->recordRefund($order);
            }
        } catch (Throwable $e) {
            log_message('error', 'Order {number}: the credit note was not issued: {message}', [
                'number'  => $order->number,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
