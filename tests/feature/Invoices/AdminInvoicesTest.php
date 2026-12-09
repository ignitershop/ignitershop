<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Models\InvoiceModel;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Invoices\ArchiveCard;

/**
 * @internal
 */
final class AdminInvoicesTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use InvoiceFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useTemporaryInvoiceStorage();
    }

    protected function tearDown(): void
    {
        $this->forgetSeller();
        $this->restoreInvoiceStorage();

        parent::tearDown();
    }

    public function testStaffWithoutOrdersManageGetsNothing(): void
    {
        $order   = $this->order();
        $invoice = (new InvoiceService())->issueForOrder($order);

        $this->get('admin/invoices')->assertRedirect();
        $this->actingAs($this->userInGroup('customer'))->get('admin/invoices/' . $invoice->id . '/pdf')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->actingAs($staff)->get('admin/invoices/' . $invoice->id . '/pdf')->assertRedirect();

        $this->postAs($staff, 'admin/invoices/' . $invoice->id . '/credit-note')->assertRedirect();
        $this->postAs($staff, 'admin/invoices/order/' . $this->order('b@example.com')->id)->assertRedirect();
        $this->seeNumRecords(1, 'invoices', []);
    }

    public function testListDetailAndDownloads(): void
    {
        $order   = $this->order();
        $invoice = (new InvoiceService())->issueForOrder($order);
        $admin   = $this->admin();

        $list = $this->actingAs($admin)->get('admin/invoices');
        $list->assertOK();
        $list->assertSee($invoice->number);
        $list->assertSee($order->number);

        $this->actingAs($admin)->get('admin/invoices?q=' . $order->number)->assertSee($invoice->number);
        $this->actingAs($admin)->get('admin/invoices?type=credit_note')->assertDontSee($invoice->number);

        $show = $this->actingAs($admin)->get('admin/invoices/' . $invoice->id);
        $show->assertOK();
        $show->assertSee(lang('Invoices.type.invoice') . ' ' . $invoice->number);
        // A download, not a boosted navigation
        $show->assertSee('class="btn btn-primary" hx-boost="false"');

        $pdf = $this->actingAs($admin)->get('admin/invoices/' . $invoice->id . '/pdf');
        $pdf->assertOK();
        $pdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->response()->getBody());

        // no e-invoice for a consumer
        foreach (['admin/invoices/' . $invoice->id . '/xml', 'admin/invoices/999999'] as $path) {
            try {
                $status = $this->actingAs($admin)->get($path)->response()->getStatusCode();
            } catch (PageNotFoundException) {
                $status = 404; // the 404 page
            }

            $this->assertSame(404, $status, $path);
        }
    }

    public function testDetailShowsTheCardsPackagesRegister(): void
    {
        $admin = $this->admin();

        // Pinned here: an installation's packages may add cards of their own
        config(InvoicesConfig::class)->detailCards = [];

        $order   = (new OrderStatus())->markPaid($this->order());
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);
        $this->actingAs($admin)->get('admin/invoices/' . $invoice->id)->assertDontSee('data-archive-card');

        config(InvoicesConfig::class)->detailCards = [ArchiveCard::class];

        $show = $this->actingAs($admin)->get('admin/invoices/' . $invoice->id);
        $show->assertOK();
        $show->assertSee('<div class="card mt-3" data-archive-card>' . $invoice->number . '</div>');

        // A card with nothing to say about a document is left out
        $this->postAs($admin, 'admin/invoices/' . $invoice->id . '/credit-note', ['reason' => 'Customer withdrew']);
        $creditNote = model(InvoiceModel::class, false)->creditNoteFor($invoice->id);
        $this->assertInstanceOf(Invoice::class, $creditNote);
        $this->actingAs($admin)->get('admin/invoices/' . $creditNote->id)->assertDontSee('data-archive-card');
    }

    public function testTheOrderDetailOffersIssueNow(): void
    {
        $order = $this->order();
        $admin = $this->admin();

        $detail = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $detail->assertOK();
        $detail->assertSee(lang('Invoices.admin.issueNow'));

        $result  = $this->postAs($admin, 'admin/invoices/order/' . $order->id);
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);
        $result->assertRedirectTo(url_to('admin-invoice-show', $invoice->id));

        $detail = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $detail->assertSee($invoice->number);
        // A download, so not boosted, with a label naming the invoice
        $this->assertStringContainsString(
            'class="ms-auto" hx-boost="false" aria-label="' . lang('Invoices.admin.downloadPdf') . ': ' . $invoice->number . '"',
            html_entity_decode((string) $detail->getBody(), ENT_QUOTES | ENT_HTML5),
        );
        $detail->assertDontSee(lang('Invoices.admin.issueNow'));
    }

    public function testACancelledOrderCannotBeIssued(): void
    {
        $order = (new OrderStatus())->cancel($this->order());

        $this->postAs($this->admin(), 'admin/invoices/order/' . $order->id)->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeNumRecords(0, 'invoices', ['order_id' => $order->id]);
    }

    public function testTheCreditNoteActionRefundsAPaidOrder(): void
    {
        $order   = (new OrderStatus())->markPaid($this->order());
        $invoice = model(InvoiceModel::class, false)->forOrder($order->id);
        $this->assertInstanceOf(Invoice::class, $invoice);

        $result     = $this->postAs($this->admin(), 'admin/invoices/' . $invoice->id . '/credit-note', ['reason' => 'Customer withdrew']);
        $creditNote = model(InvoiceModel::class, false)->creditNoteFor($invoice->id);

        $this->assertInstanceOf(Invoice::class, $creditNote);
        $result->assertRedirectTo(url_to('admin-invoice-show', $creditNote->id));
        $this->assertSame('Customer withdrew', $creditNote->data['reason']);
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'refunded']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'to_status' => 'refunded', 'note' => 'Customer withdrew']);
        $this->seeNumRecords(1, 'payments', ['order_id' => $order->id, 'type' => 'refund']);
        $this->seeNumRecords(1, 'invoices', ['order_id' => $order->id, 'type' => 'credit_note']);
    }

    private function order(string $email = 'jana@example.com'): Order
    {
        return $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => $email]);
    }
}
