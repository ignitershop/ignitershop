<?php

declare(strict_types=1);

namespace Tests\Feature\Invoices;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Invoices\Entities\Invoice;
use IgniterShop\Invoices\Libraries\InvoiceLinks;
use IgniterShop\Invoices\Services\InvoiceService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Invoices\InvoiceFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;

/**
 * The customer's PDF download: signed URL or owner, like the order page.
 *
 * @internal
 */
final class InvoiceDownloadTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use InvoiceFixtures;
    use OrderFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
        $this->useTemporaryInvoiceStorage();
    }

    protected function tearDown(): void
    {
        auth()->logout();
        $this->restoreInvoiceStorage();
        $this->restoreSigningKey();

        parent::tearDown();
    }

    public function testTheSignedLinkDownloadsThePdf(): void
    {
        [$order, $invoice] = $this->invoiced();

        $result = $this->get($this->relativeUrl((new InvoiceLinks())->signedUrl($order, $invoice)));

        $result->assertOK();
        $result->assertHeader('Content-Type', 'application/pdf');
        $result->assertHeader('Content-Disposition', 'attachment; filename="' . $invoice->fileName() . '"');
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringStartsWith('%PDF-', (string) $result->response()->getBody());
    }

    public function testTheSignedOrderPageLinksTheDocuments(): void
    {
        [$order, $invoice] = $this->invoiced();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(lang('Invoices.type.invoice') . ' ' . $invoice->number);
        $this->assertStringContainsString('orders/' . $order->public_id . '/invoices/' . $invoice->number . '?expires=', html_entity_decode((string) $result->response()->getBody()));
    }

    public function testAnExpiredLinkShowsTheExpiredPage(): void
    {
        [$order, $invoice] = $this->invoiced();
        $url               = $this->relativeUrl((new InvoiceLinks())->signedUrl($order, $invoice));

        Time::setTestNow(Time::now()->addDays(91));

        try {
            $result = $this->get($url);
        } finally {
            Time::setTestNow();
        }

        $result->assertStatus(410);
        $result->assertSee(lang('Orders.link.title'));
        $this->assertStringNotContainsString('%PDF-', (string) $result->response()->getBody());
    }

    public function testTheOwnerDownloadsWithoutASignature(): void
    {
        $user              = $this->makeUser();
        [$order, $invoice] = $this->invoiced(['userId' => (int) $user->id]);

        $this->actingAs($user)->get('orders/' . $order->public_id . '/invoices/' . $invoice->number)->assertOK();
    }

    public function testOthersGetNothing(): void
    {
        [$order, $invoice] = $this->invoiced();
        [$other, $foreign] = $this->invoiced(['email' => 'other@example.com']);
        $path              = 'orders/' . $order->public_id . '/invoices/' . $invoice->number;

        // no signature, a stranger signed in, a forged signature
        $this->assertNotFound($path);
        $this->assertNotFound($path . '?signature=abc');
        auth()->logout();
        $this->actingAs($this->makeUser());
        $this->assertNotFound($path);
        auth()->logout();

        // another order's signature, another order's invoice number
        $otherUrl = $this->relativeUrl((new InvoiceLinks())->signedUrl($other, $foreign));
        $this->assertNotFound(str_replace($other->public_id, $order->public_id, $otherUrl));
        $orderUrl = $this->relativeUrl((new OrderLinks())->signedUrl($order));
        $this->assertNotFound(str_replace('orders/' . $order->public_id, 'orders/' . $order->public_id . '/invoices/' . $foreign->number, $orderUrl));
        $this->assertNotFound('orders/' . $order->public_id . '/invoices/F0000000000');
    }

    /**
     * @param array<string, mixed> $checkout
     *
     * @return array{Order, Invoice}
     */
    private function invoiced(array $checkout = []): array
    {
        $order = $this->placeOrder([$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1], $checkout);

        return [$order, (new InvoiceService())->issueForOrder($order)];
    }

    private function assertNotFound(string $path): void
    {
        try {
            $status = $this->get($path)->response()->getStatusCode();
        } catch (PageNotFoundException) {
            $status = 404; // the 404 page
        }

        $this->assertSame(404, $status, $path);
    }
}
