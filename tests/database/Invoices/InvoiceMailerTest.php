<?php

declare(strict_types=1);

namespace Tests\Database\Invoices;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Email;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Jobs\InvoiceMailJob;
use IgniterShop\Invoices\Libraries\InvoiceMailer;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Config\Orders;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use RuntimeException;

/**
 * @internal
 */
final class InvoiceMailerTest extends DatabaseTestCase
{
    use CartFixtures;
    use InvoiceFixtures;
    use OrderFixtures;
    use SignsUrls;

    private MockEmail $email;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
        $this->useTemporaryInvoiceStorage();

        $this->email = new MockEmail(config(Email::class));
        Services::injectMock('email', $this->email);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        $this->forgetSeller();
        $this->restoreInvoiceStorage();
        $this->restoreSigningKey();

        parent::tearDown();
    }

    public function testPayingQueuesTheMailAndTheJobSendsThePdf(): void
    {
        $this->setSeller(['companyName' => 'Demo Ltd', 'companyId' => '12345678']);
        $order   = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);

        $jobs = array_values(array_filter($this->queuedMails(), static fn (array $job): bool => $job[0] === InvoiceMailer::JOB));
        $this->assertSame([[InvoiceMailer::JOB, ['invoice_id' => $invoice->id]]], $jobs);

        (new InvoiceMailJob($jobs[0][1]))->process();

        $this->assertSame([$order->email], $this->email->archive['recipients'] ?? null);
        $this->assertSame(lang('Invoices.mail.invoice.subject', [$invoice->number]), $this->email->archive['subject'] ?? null);

        $body = (string) ($this->email->archive['body'] ?? '');
        $this->assertStringContainsString($order->number, $body);
        $this->assertStringContainsString(lang('Mail.seller.companyId') . ': 12345678', $body);
        $this->assertStringContainsString('orders/' . $order->public_id . '?expires=', html_entity_decode($body));

        $attachments = $this->email->archive['attachments'] ?? [];
        $this->assertCount(1, $attachments);
        $this->assertSame($invoice->fileName(), $attachments[0]['name'][1] ?? null);
        $this->assertSame('application/pdf', $attachments[0]['type'] ?? null);
        $this->assertFileExists((string) $attachments[0]['name'][0]);
        // The attachment carries the PDF itself, not its path
        $this->assertStringStartsWith('%PDF', base64_decode((string) ($attachments[0]['content'] ?? ''), true) ?: '');
    }

    public function testTheCreditNoteMailIsInTheOrderLanguage(): void
    {
        $order      = $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['locale' => Locales::second()]);
        $service    = new InvoiceService();
        $creditNote = $service->creditNote($service->issueForOrder($order));

        (new InvoiceMailer())->send($creditNote->id);

        $this->assertSame(lang('Invoices.mail.credit_note.subject', [$creditNote->number], Locales::second()), $this->email->archive['subject'] ?? null);
        $this->assertStringContainsString(format_money((int) $creditNote->data['totals']['payable'], Locales::second()), (string) ($this->email->archive['body'] ?? ''));
        $this->assertSame(Locales::default(), service('language')->getLocale());
    }

    public function testTheInvoiceMailShowsTheOrderStepsWhenTheyAreOn(): void
    {
        $order   = (new OrderStatus())->markPaid($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);

        $this->assertStringNotContainsString('data-order-progress', (new InvoiceMailer())->render($invoice, $order));

        $config               = config(Orders::class);
        $config->mailProgress = true;

        try {
            $html = (new InvoiceMailer())->render($invoice, $order);
        } finally {
            $config->mailProgress = false;
        }

        $this->assertStringContainsString('data-order-progress', $html);
        $this->assertMatchesRegularExpression('#data-step="paid" data-state="current"#', $html);

        // A credit note says the order is refunded: no steps, "paid" would not be true any more
        $service              = new InvoiceService();
        $creditNote           = $service->creditNote($invoice);
        $config->mailProgress = true;

        try {
            $creditHtml = (new InvoiceMailer())->render($creditNote, $order);
        } finally {
            $config->mailProgress = false;
        }

        $this->assertStringNotContainsString('data-order-progress', $creditHtml);
    }

    public function testAFailedSendThrowsSoTheQueueRetries(): void
    {
        $invoice                  = (new InvoiceService())->issueForOrder($this->placeOrder([$this->makeVariant('A-1', 1000) => 1]));
        $this->email->returnValue = false;

        $this->expectException(RuntimeException::class);
        (new InvoiceMailer())->send($invoice->id);
    }

    public function testAMissingInvoiceIsSkipped(): void
    {
        (new InvoiceMailer())->send(999_999);

        $this->assertNull($this->email->archive);
    }

    public function testTheJobIsRegistered(): void
    {
        $this->assertSame(InvoiceMailJob::class, config('Queue')->resolveJobClass(InvoiceMailer::JOB));
    }
}
