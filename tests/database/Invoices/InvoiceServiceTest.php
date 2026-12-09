<?php

declare(strict_types=1);

namespace Tests\Database\Invoices;

use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Cart\Services\CartCalculator;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Contracts\EInvoiceRequirementInterface;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Exceptions\InvoiceException;
use IgniterShop\Invoices\Libraries\InvoiceMailer;
use IgniterShop\Invoices\Libraries\NoEInvoiceRequirement;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\PaymentModel;
use IgniterShop\Orders\Services\OrderPlacementService;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Cart\SpreadDiscount;

/**
 * @internal
 */
final class InvoiceServiceTest extends DatabaseTestCase
{
    use CartFixtures;
    use InvoiceFixtures;
    use OrderFixtures;

    private OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        // Numbers in the form the assertions spell out, with or without a country pack
        config(InvoicesConfig::class)->numberPrefixes = ['invoice' => 'F', 'credit_note' => 'D'];

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useTemporaryInvoiceStorage();
        $this->status = new OrderStatus();
    }

    protected function tearDown(): void
    {
        $this->forgetSeller();
        $this->restoreInvoiceStorage();

        parent::tearDown();
    }

    public function testPayingABankTransferOrderIssuesThePaidInvoice(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2]);
        $this->assertNull($this->invoiceOf($order));

        $order   = $this->status->markPaid($order);
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);
        $this->assertSame('F' . date('Y') . '000001', $invoice->number);
        $this->assertSame('invoice', $invoice->type);
        $this->assertSame($order->total_gross, $invoice->total_gross);
        $this->assertSame(self::sortedKeys(['net' => 2490, 'vat' => 0, 'gross' => 2490, 'prepaid' => 2490, 'payable' => 0]), self::sortedKeys($invoice->data['totals']));
        $this->assertTrue($invoice->data['payment']['paid']);
        $this->assertSame($invoice->data['issue_date'], $invoice->due_date);
        $this->assertSame($order->number, $invoice->data['payment']['reference']);
        $this->assertContains([InvoiceMailer::JOB, ['invoice_id' => $invoice->id]], $this->queuedMails());
    }

    public function testCashOnDeliveryIsInvoicedWhenShippedNotBefore(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['paymentMethodCode' => 'cash_on_delivery']);

        $order = $this->status->change($order, Status::Processing);
        $this->assertNull($this->invoiceOf($order));

        $order   = $this->status->change($order, Status::Shipped);
        $invoice = $this->invoiceOf($order);

        $this->assertInstanceOf(Invoice::class, $invoice);
        $this->assertFalse($invoice->data['payment']['paid']);
        $this->assertSame('10', $invoice->data['payment']['means_code']);
        $this->assertSame($order->total_gross, $invoice->data['totals']['payable']);
        $this->assertSame(Time::parse($invoice->data['issue_date'])->addDays(7)->format('Y-m-d'), $invoice->due_date);

        // Paying on delivery later issues nothing new.
        $this->status->markPaid($order);
        $this->seeNumRecords(1, 'invoices', ['order_id' => $order->id]);
    }

    public function testBankTransferIsNotInvoicedOnShipment(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $order = $this->status->change($order, Status::Processing);
        $order = $this->status->change($order, Status::Shipped);

        $this->assertNull($this->invoiceOf($order));
    }

    public function testIssuingIsIdempotent(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $service = new InvoiceService();

        $first  = $service->issueForOrder($order);
        $second = $service->issueForOrder($order);
        $this->status->markPaid($order);

        $this->assertSame($first->id, $second->id);
        $this->seeNumRecords(1, 'invoices', ['order_id' => $order->id]);
        $this->seeInDatabase('sequences', ['name' => 'invoices', 'last_value' => 1]);
        $this->assertCount(1, array_filter($this->queuedMails(), static fn (array $job): bool => $job[0] === InvoiceMailer::JOB));
    }

    public function testACancelledOrderIsNotInvoiced(): void
    {
        $order = $this->status->cancel($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));

        $this->expectException(InvoiceException::class);
        (new InvoiceService())->issueForOrder($order);
    }

    public function testVatLinesReproduceTheOrderBreakdownExactly(): void
    {
        $this->vatPayerSeller();
        $order = $this->placeOrderWithDiscount([
            $this->makeVariant('A-1', 999)                      => 3,
            $this->makeVariant('B-1', 1250, [], 'reduced')      => 1,
            $this->makeVariant('C-1', 333, [], 'super_reduced') => 2,
        ], 777);

        $invoice = (new InvoiceService())->issueForOrder($order);
        $data    = $invoice->data;

        $this->assertTrue($data['seller_vat_payer']);
        $this->assertSame(
            self::sortedKeys($order->vat_breakdown ?? []),
            self::sortedKeys(array_map(static fn (array $row): array => ['rate' => $row['rate'], 'gross' => $row['gross'], 'net' => $row['taxable'], 'vat' => $row['vat']], $data['vat_breakdown'])),
        );
        $this->assertSame($order->total_gross, $data['totals']['gross']);
        $this->assertSame($order->total_vat, $data['totals']['vat']);
        $this->assertSame($order->total_gross - $order->total_vat, $data['totals']['net']);

        $kinds = array_count_values(array_column($data['lines'], 'kind'));
        $this->assertSame(['item' => 3, 'shipping' => 3, 'payment_fee' => 3, 'discount' => 3], $kinds);

        foreach ($data['lines'] as $line) {
            $this->assertSame($line['gross'], $line['net'] + $line['vat']);
            $this->assertSame('C62', $line['unit_code']);
            $this->assertSame('S', $line['vat_category']);
            $this->assertSame($line['kind'] === 'discount' ? -1 : 1, $line['quantity'] <=> 0);
        }

        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], array_column($data['lines'], 'id'));
    }

    public function testNonVatPayerShowsNoVat(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2, $this->makeVariant('B-1', 500, [], 'reduced') => 1]);

        $invoice = (new InvoiceService())->issueForOrder($order);
        $data    = $invoice->data;

        $this->assertFalse($invoice->sellerIsVatPayer());
        $this->assertFalse($invoice->einvoice_required);
        $this->assertSame([], $data['vat_breakdown']);
        $this->assertSame(0, $data['totals']['vat']);
        $this->assertSame($order->total_gross, $data['totals']['net']);

        foreach ($data['lines'] as $line) {
            $this->assertNull($line['vat_rate']);
            $this->assertSame(0, $line['vat']);
            $this->assertSame($line['gross'], $line['net']);
        }
    }

    public function testAnOrderPlacedWithoutVatIsInvoicedWithoutVat(): void
    {
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 2]);
        $this->assertFalse($order->sellerIsVatPayer());

        // The seller registers for VAT before the order is invoiced: the
        // order has no VAT to invoice, so the invoice has none either.
        $this->vatPayerSeller();
        $invoice = (new InvoiceService())->issueForOrder($order);

        $this->assertFalse($invoice->sellerIsVatPayer());
        $this->assertSame([], $invoice->data['vat_breakdown']);
        $this->assertSame(0, $invoice->data['totals']['vat']);
        $this->assertSame($order->total_gross, $invoice->data['totals']['gross']);
    }

    public function testTheSnapshotIgnoresLaterChanges(): void
    {
        $this->vatPayerSeller();
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['companyName' => 'Buyer Ltd', 'companyId' => '87654321']);
        $invoice = (new InvoiceService())->issueForOrder($order);

        $this->setSeller(['companyName' => 'Iná firma', 'vatId' => '']);
        db_connect()->table('orders')->where('id', $order->id)->update(['billing_address' => json_encode(['name' => 'Someone Else'])]);
        db_connect()->table('order_items')->where('order_id', $order->id)->update(['name' => 'Renamed']);

        $reloaded = model(InvoiceModel::class, false)->find($invoice->id);
        $this->assertInstanceOf(Invoice::class, $reloaded);
        $this->assertSame('Demo Ltd', $reloaded->data['seller']['name']);
        $this->assertTrue($reloaded->sellerIsVatPayer());
        $this->assertSame('Buyer Ltd', $reloaded->data['buyer']['company']);
        $this->assertSame('87654321', $reloaded->data['buyer']['company_id']);
        $this->assertSame('Produkt A-1', $reloaded->data['lines'][0]['name']);
        $this->assertSame($invoice->data, $reloaded->data);
    }

    public function testRefundIssuesACreditNoteAndRecordsTheRefund(): void
    {
        $this->vatPayerSeller();
        $order   = $this->status->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 2]));
        $invoice = $this->invoiceOf($order);
        $this->assertInstanceOf(Invoice::class, $invoice);

        $this->status->changePayment($order, PaymentStatus::Refunded);

        $creditNote = model(InvoiceModel::class, false)->creditNoteFor($invoice->id);
        $this->assertInstanceOf(Invoice::class, $creditNote);
        $this->assertSame('D' . date('Y') . '000001', $creditNote->number);
        $this->assertSame('credit_note', $creditNote->type);
        $this->assertSame('381', $creditNote->data['type_code']);
        $this->assertSame($invoice->id, $creditNote->references_invoice_id);
        $this->assertSame(-$invoice->total_gross, $creditNote->total_gross);
        $this->assertSame(['number' => $invoice->number, 'issue_date' => $invoice->data['issue_date']], $creditNote->data['preceding_invoice']);
        $this->assertSame(-$invoice->data['totals']['vat'], $creditNote->data['totals']['vat']);
        $this->assertSame(-$invoice->data['totals']['net'], $creditNote->data['totals']['net']);
        $this->assertSame($creditNote->total_gross, $creditNote->data['totals']['payable']);

        foreach ($creditNote->data['lines'] as $index => $line) {
            $original = $invoice->data['lines'][$index];
            $this->assertSame(-$original['quantity'], $line['quantity']);
            $this->assertSame(-$original['gross'], $line['gross']);
            $this->assertSame(-$original['vat'], $line['vat']);
            $this->assertSame($original['unit_price_gross'], $line['unit_price_gross']);
        }

        $this->assertSame(-$invoice->data['vat_breakdown'][0]['vat'], $creditNote->data['vat_breakdown'][0]['vat']);

        $payment = model(PaymentModel::class, false)->firstPayment($order->id);
        $this->seeInDatabase('payments', [
            'order_id'  => $order->id,
            'type'      => 'refund',
            'parent_id' => $payment?->id,
            'amount'    => $order->total_gross,
            'status'    => 'refunded',
        ]);

        // Asking again changes nothing.
        $again = (new InvoiceService())->creditNote($invoice, 'Again');
        $this->assertSame($creditNote->id, $again->id);
        $this->seeNumRecords(1, 'payments', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testCreditNoteOfAnUnpaidInvoiceRecordsNoRefund(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['paymentMethodCode' => 'cash_on_delivery']);
        $invoice = (new InvoiceService())->issueForOrder($order);

        $creditNote = (new InvoiceService())->creditNote($invoice, 'Parcel returned');

        $this->assertSame('Parcel returned', $creditNote->data['reason']);
        $this->seeNumRecords(0, 'payments', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testACreditNoteCannotBeCredited(): void
    {
        $order      = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $service    = new InvoiceService();
        $creditNote = $service->creditNote($service->issueForOrder($order));

        $this->expectException(InvoiceException::class);
        $service->creditNote($creditNote);
    }

    public function testRecordRefundIsIdempotent(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $service = new InvoiceService();

        $first = $service->recordRefund($order);
        $this->assertSame($first->id, $service->recordRefund($order)->id);
        $this->seeNumRecords(1, 'payments', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testIssuedInvoicesAreImmutable(): void
    {
        $order   = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1]);
        $invoice = (new InvoiceService())->issueForOrder($order);
        $model   = model(InvoiceModel::class, false);

        $this->assertTrue($model->update($invoice->id, ['pdf_path' => '2026/' . $invoice->number . '.pdf']));

        foreach ([['number' => 'F1'], ['data' => '{}'], ['total_gross' => 1], ['pdf_path' => null, 'due_date' => '2030-01-01']] as $change) {
            try {
                $model->update($invoice->id, $change);
                $this->fail('An issued field changed: ' . implode(', ', array_keys($change)));
            } catch (InvoiceException) {
                // expected
            }
        }

        $this->expectException(InvoiceException::class);
        $model->delete($invoice->id);
    }

    public function testADocumentTheRuleAsksForGetsAStoredEInvoice(): void
    {
        $this->vatPayerSeller();
        $order = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], [
            'companyName' => 'Buyer Ltd',
            'companyId'   => '87654321',
            'taxId'       => '2021111111',
            'vatId'       => 'SK2021111111',
        ]);

        // A rule of the test's own: the seller and the buyer arrive from the snapshot.
        $rule = new class () implements EInvoiceRequirementInterface {
            public function isRequired(array $seller, array $buyer, DateTimeInterface $issueDate): bool
            {
                return ($seller['vat_payer'] ?? false) === true
                    && ($seller['country_code'] ?? '') === 'SK'
                    && ($buyer['tax_id'] ?? '') === '2021111111'
                    && $issueDate->format('Y') === '2027';
            }
        };
        $service = new InvoiceService(requirement: $rule);

        $invoice = $service->issueForOrder($order, Time::parse('2027-02-01 10:00:00'));

        $this->assertTrue($invoice->einvoice_required);
        $this->assertSame('pending', $invoice->einvoice_status);
        $this->assertSame('2027/' . $invoice->number . '.xml', $invoice->xml_path);
        $this->assertSame('F2027000001', $invoice->number);
        $this->assertStringContainsString('<cbc:ID>F2027000001</cbc:ID>', (string) file_get_contents(config(InvoicesConfig::class)->storagePath . '/' . $invoice->xml_path));

        $creditNote = $service->creditNote($invoice, null, Time::parse('2027-02-10 10:00:00'));
        $this->assertTrue($creditNote->einvoice_required);
        $this->assertNotNull($creditNote->xml_path);
    }

    public function testWithoutACountryRuleNoDocumentNeedsAnEInvoice(): void
    {
        $this->assertSame(NoEInvoiceRequirement::class, get_class_vars(InvoicesConfig::class)['einvoiceRequirement']);

        // Pinned: a country pack installed next to the platform registers its own rule.
        config(InvoicesConfig::class)->einvoiceRequirement = NoEInvoiceRequirement::class;

        $this->vatPayerSeller();
        $consumer = (new InvoiceService())->issueForOrder($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]), Time::parse('2027-02-01'));
        $business = (new InvoiceService())->issueForOrder($this->placeOrder([$this->makeVariant('B-1', 1000) => 1], ['email' => 'b@example.com', 'taxId' => '2021111111']), Time::parse('2027-02-01'));

        foreach ([$consumer, $business] as $invoice) {
            $this->assertFalse($invoice->einvoice_required);
            $this->assertSame('not_required', $invoice->einvoice_status);
            $this->assertNull($invoice->xml_path);
        }
    }

    private function invoiceOf(Order $order): ?Invoice
    {
        return model(InvoiceModel::class, false)->forOrder($order->id);
    }

    /**
     * Courier and cash on delivery, with a discount of the given amount.
     *
     * @param array<int, int> $lines
     */
    private function placeOrderWithDiscount(array $lines, int $discount): Order
    {
        $discounts = new SpreadDiscount($discount);

        $order = (new OrderPlacementService(calculator: new CartCalculator(discounts: $discounts)))
            ->place($this->cartWith($lines), $this->checkoutData(['paymentMethodCode' => 'cash_on_delivery']));

        $this->assertSame($discount, $order->discount_gross);
        $this->assertGreaterThan(0, $order->shipping_gross);
        $this->assertGreaterThan(0, $order->payment_fee_gross);

        return $order;
    }
}
