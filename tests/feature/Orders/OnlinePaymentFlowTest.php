<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\TestResponse;
use Config\Filters;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Libraries\PaymentRedirect;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Testing\Payments\FakeGateway;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The customer's side of an online payment and the gateway's notification,
 * through the full filter stack (CSRF, CSP, htmx boost).
 *
 * @internal
 */
final class OnlinePaymentFlowTest extends DatabaseTestCase
{
    use CartFixtures;
    use OnlineGatewayFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;

    /**
     * Test requests come from 0.0.0.0 (no REMOTE_ADDR): that address plays
     * the gateway's in the allow-list.
     */
    private const string TEST_CLIENT = '0.0.0.0';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useSigningKey();
        $this->enableOnlineGateway();

        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');
    }

    protected function tearDown(): void
    {
        $this->forgetOnlineGateway();
        $this->restoreSigningKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');

        parent::tearDown();
    }

    public function testTheNotificationRouteSkipsCsrfInTheAppRegistrar(): void
    {
        /** @var array{except: list<string>} $csrf */
        $csrf = config(Filters::class)->globals['before']['csrf'];

        $this->assertContains('payments/notify/*', $csrf['except']);
    }

    public function testTheOrderPageOffersToPayAnUnpaidOnlineOrder(): void
    {
        $order = $this->onlineOrder();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $result->assertSee(FakeGateway::INSTRUCTIONS);
        $result->assertSee('data-pay-online');
        $this->assertStringContainsString('orders/' . $order->public_id . '/pay', $result->getBody());
    }

    public function testPayRedirectsAPlainFormToTheGateway(): void
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();

        $result = $this->post($this->relativeUrl(PaymentRedirect::payUrl($order)), [csrf_token() => csrf_hash()]);

        $result->assertStatus(303);
        $this->assertSame($this->gatewayUrl(), $result->getRedirectUrl());
        $this->assertTrue((new PaymentRedirect())->granted($order));
        $this->assertStringContainsString('payments/return/' . $order->public_id, (string) $this->gateway->lastData()['url_paid']);
    }

    public function testPayAnswersABoostedFormWithHxRedirect(): void
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();

        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true', 'HX-Current-URL' => 'https://shop.example/orders/' . $order->public_id])
            ->post($this->relativeUrl(PaymentRedirect::payUrl($order)), [csrf_token() => csrf_hash()]);

        $result->assertStatus(200);
        $result->assertHeader('HX-Redirect', $this->gatewayUrl());
    }

    public function testPayNeedsTheSignedLink(): void
    {
        $order = $this->onlineOrder();

        $this->expectException(PageNotFoundException::class);
        $this->post('orders/' . $order->public_id . '/pay', [csrf_token() => csrf_hash()]);
    }

    public function testAGatewayFailureGoesBackToTheOrderPageWithAMessage(): void
    {
        $order = $this->onlineOrder();
        $this->gateway->failWith('timeout');

        $result = $this->post($this->relativeUrl(PaymentRedirect::payUrl($order)), [csrf_token() => csrf_hash()]);

        $result->assertRedirectTo((new OrderLinks())->signedUrl($order));
        $this->assertSame(lang('Orders.online.gatewayError'), session()->getFlashdata('error'));
    }

    public function testTheReturnPageNeverTrustsItsParameters(): void
    {
        $order = $this->startedOrder();

        // The URL claims PAID; the gateway still says PENDING.
        $this->gatewayReports($order, 'PENDING');
        $result = $this->withSession($this->grant($order))
            ->get('payments/return/' . $order->public_id . '?id=' . $this->transId . '&refId=' . $order->number . '&status=PAID');

        $result->assertRedirectTo((new OrderLinks())->signedUrl($order));
        $this->assertSame('pending', session()->getFlashdata('paymentResult'));
        $this->assertSame('pending', $this->reload($order)->payment_status);
        $this->assertSame(['action' => 'status', 'data' => ['transId' => $this->transId]], $this->gateway->lastRequest());
    }

    public function testTheReturnPageFetchesAPaidStatusAndShowsIt(): void
    {
        $order = $this->startedOrder();

        $this->gatewayReports($order, 'PAID');
        $result = $this->withSession($this->grant($order))->get('payments/return/' . $order->public_id);

        $result->assertRedirectTo((new OrderLinks())->signedUrl($order));
        $this->assertSame('paid', $this->reload($order)->payment_status);

        $page = $this->withSession(['paymentResult' => 'paid', '__ci_vars' => ['paymentResult' => 'new']])
            ->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));
        $page->assertSee(lang('Orders.online.result.paid'));
        $page->assertDontSee('data-pay-online');

        // Paid: Cart, Checkout, Confirmation, all done, and no Payment step.
        $body  = (string) $page->response()->getBody();
        $steps = substr($body, (int) strpos($body, 'data-order-steps'), 1500);
        $steps = substr($steps, 0, (int) strpos($steps, '</nav>'));
        $this->assertSame(3, substr_count($steps, '<li'));
        $this->assertSame(3, substr_count($steps, '✓'));
        $this->assertStringNotContainsString(lang('Cart.steps.payment'), $steps);
        $this->assertStringNotContainsString('aria-current', $steps);
    }

    #[DataProvider('provideComingBackWithoutPayingKeepsPaymentAsTheCurrentStep')]
    public function testComingBackWithoutPayingKeepsPaymentAsTheCurrentStep(string $result): void
    {
        $order = $this->startedOrder();

        $page = $this->withSession(['paymentResult' => $result, '__ci_vars' => ['paymentResult' => 'new']])
            ->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $body  = (string) $page->response()->getBody();
        $steps = substr($body, (int) strpos($body, 'data-order-steps'), 2000);
        $steps = substr($steps, 0, (int) strpos($steps, '</nav>'));
        $this->assertSame(4, substr_count($steps, '<li'));
        $this->assertSame(2, substr_count($steps, '✓'));
        $this->assertStringContainsString('aria-current="step">' . esc(lang('Cart.steps.payment')), $steps);
        $page->assertSee('data-pay-online');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideComingBackWithoutPayingKeepsPaymentAsTheCurrentStep(): iterable
    {
        yield 'pending' => ['pending'];

        yield 'cancelled' => ['cancelled'];
    }

    public function testAnotherBrowserComingBackSeesNothingOfTheOrder(): void
    {
        $order = $this->startedOrder();
        $this->gatewayReports($order, 'PENDING');

        $result = $this->get('payments/return/' . $order->public_id);

        $result->assertOK();
        $result->assertSee(lang('Orders.online.returnBody'));
        $result->assertDontSee($order->number);
        $result->assertDontSee($order->email);
    }

    public function testAVerifiedNotificationWithoutCsrfTokenMarksTheOrderPaid(): void
    {
        $order = $this->startedOrder();
        $this->gatewayReports($order, 'PAID');

        $this->notify($this->notification())->assertStatus(200);

        $this->assertSame('paid', $this->reload($order)->payment_status);
    }

    public function testANotificationWithAWrongSecretOrFromElsewhereIsForbidden(): void
    {
        $order = $this->startedOrder();

        $this->notify($this->notification(['secret' => 'nope']))->assertStatus(403);
        $this->notify($this->notification(), '192.0.2.10')->assertStatus(403);
        $this->notify($this->notification(), self::TEST_CLIENT, 'bank_transfer')->assertStatus(403);

        $this->assertSame('pending', $this->reload($order)->payment_status);
        $this->assertCount(1, $this->gateway->requests);
    }

    public function testAnUnreachableGatewayAsksForARetry(): void
    {
        $this->startedOrder();
        $this->gateway->failWith('timeout');

        $this->notify($this->notification())->assertStatus(503);
    }

    private function notify(string $body, string $allowedIp = self::TEST_CLIENT, string $code = 'online'): TestResponse
    {
        $this->gateway->allowedIp = $allowedIp;

        return $this->withHeaders(['Content-Type' => 'application/json'])->withBody($body)->post('payments/notify/' . $code);
    }

    private function onlineOrder(): Order
    {
        return $this->placeOrder([$this->makeVariant('A-1', 1000) => 1], ['paymentMethodCode' => 'online']);
    }

    private function startedOrder(): Order
    {
        $order = $this->onlineOrder();
        $this->gatewayCreates();
        $this->assertNotNull((new OnlinePayments())->begin($order, 'https://shop.example/payments/return/' . $order->public_id));

        return $order;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function grant(Order $order): array
    {
        return [PaymentRedirect::SESSION_KEY => [$order->public_id => time() + 600]];
    }

    private function reload(Order $order): Order
    {
        $order = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $order);

        return $order;
    }
}
