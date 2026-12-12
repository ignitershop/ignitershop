<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Core\Libraries\CountryNames;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;

/**
 * The actions card of the admin order detail: one button per allowed
 * status and payment status change, posted through htmx or as a plain
 * form.
 *
 * @internal
 */
final class AdminOrderActionsTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    public function testRendersAButtonForEachAllowedChangeOnly(): void
    {
        $order  = $this->order();
        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertOK();
        $result->assertSee('id="order-actions"');
        $result->assertSee('data-status-action="processing"');
        $result->assertSee('data-status-action="cancelled"');
        $result->assertSee('data-payment-action="paid"');
        $result->assertSee('data-payment-action="failed"');
        $result->assertDontSee('data-status-action="shipped"');
        $result->assertDontSee('data-status-action="completed"');
        $result->assertDontSee('data-payment-action="refunded"');
        $result->assertDontSee('data-ship-details');
        $result->assertSee(lang('Orders.admin.transitions.processing'));
        $result->assertSee(lang('Orders.admin.paymentTransitions.paid'));
        $this->assertStringContainsString('hx-confirm="' . esc(lang('Orders.admin.confirmCancel', [$order->number]), 'attr') . '"', (string) $result->response()->getBody());
        $result->assertSee('hx-trigger="order-changed from:body"');
        // The order is a bank transfer that is not paid: the payment is the one primary action.
        $this->assertSame(1, substr_count($this->actionsCard($result), 'btn-primary'));
        $this->assertMatchesRegularExpression('#data-payment-action="paid">(?:(?!</form>).)*btn-primary#s', $this->actionsCard($result));
        $this->assertDoesNotMatchRegularExpression('#data-status-action="processing">(?:(?!</form>).)*btn-primary#s', $this->actionsCard($result));
        // The payment form comes before the step it unlocks.
        $this->assertLessThan(strpos($this->actionsCard($result), 'data-status-action="processing"'), strpos($this->actionsCard($result), 'data-payment-action="paid"'));
    }

    public function testAnOrderPaidOnDeliveryKeepsProcessingAsThePrimaryStep(): void
    {
        $order = $this->order();
        $this->db->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'cash_on_delivery']);

        $card = $this->actionsCard($this->actingAs($this->admin())->get('admin/orders/' . $order->id));

        $this->assertSame(1, substr_count($card, 'btn-primary'));
        $this->assertMatchesRegularExpression('#data-status-action="processing">(?:(?!</form>).)*btn-primary#s', $card);
        $this->assertDoesNotMatchRegularExpression('#data-payment-action="paid">(?:(?!</form>).)*btn-primary#s', $card);
    }

    public function testAnUnknownPaymentMethodKeepsProcessingAsThePrimaryStep(): void
    {
        $order = $this->order();
        $this->db->table('orders')->where('id', $order->id)->update(['payment_method_code' => 'no_such_method']);

        $card = $this->actionsCard($this->actingAs($this->admin())->get('admin/orders/' . $order->id));

        $this->assertMatchesRegularExpression('#data-status-action="processing">(?:(?!</form>).)*btn-primary#s', $card);
        $this->assertDoesNotMatchRegularExpression('#data-payment-action="paid">(?:(?!</form>).)*btn-primary#s', $card);
    }

    public function testPrepaidOrderGetsProcessingAsPrimaryOncePaid(): void
    {
        $order = $this->order();
        (new OrderStatus())->markPaid($order);

        $card = $this->actionsCard($this->actingAs($this->admin())->get('admin/orders/' . $order->id));

        $this->assertMatchesRegularExpression('#data-status-action="processing">(?:(?!</form>).)*btn-primary#s', $card);
        $this->assertStringNotContainsString('data-payment-action="paid"', $card);
    }

    public function testInstructionsStayOpenAfterAFailedPayment(): void
    {
        $order = $this->order();
        (new OrderStatus())->changePayment($order, PaymentStatus::Failed);

        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertSee('data-payment-instructions');
        $result->assertDontSee('data-instructions-collapsed');
    }

    public function testPaymentInstructionsCollapseOnceTheOrderIsPaid(): void
    {
        $order = $this->order();

        $unpaid = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $unpaid->assertSee('data-payment-instructions');
        $unpaid->assertDontSee('data-instructions-collapsed');

        (new OrderStatus())->markPaid($order);

        $paid = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $paid->assertSee('data-instructions-collapsed');
        $paid->assertSee(lang('Orders.admin.paymentInstructions'));
    }

    public function testShippingOffersTrackingAndAFinishedOrderOnlyItsPayment(): void
    {
        $order = (new OrderStatus())->change($this->order(), Status::Processing);

        $processing = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $processing->assertSee('data-status-action="shipped"');
        $processing->assertSee('data-ship-details');
        // Real labels, not placeholders, for the shipping details
        $processing->assertSeeElement('label[for=ship-tracking-number]');
        $processing->assertSeeElement('label[for=ship-tracking-url]');
        $processing->assertSeeElement('label[for=ship-note]');
        $processing->assertDontSee('data-status-action="processing"');

        $order = (new OrderStatus())->change($order, Status::Shipped);
        $order = (new OrderStatus())->change($order, Status::Completed);
        (new OrderStatus())->markPaid($order);

        $completed = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $card      = $this->actionsCard($completed);
        $this->assertStringNotContainsString('data-status-action', $card);
        $this->assertStringContainsString('data-payment-action="refunded"', $card);
        $this->assertStringNotContainsString('btn-primary', $card);
    }

    public function testHtmxChangeAnswersWithTheActionsCard(): void
    {
        $order = $this->order();

        $result = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/status', ['status' => 'processing']);

        $result->assertOK();
        $this->assertStringContainsString('order-changed', $result->response()->getHeaderLine('HX-Trigger'));
        $result->assertSee('id="order-actions"');
        $result->assertSee('data-status-action="shipped"');
        $result->assertSee(lang('Orders.admin.statusChanged'));
        $result->assertDontSee('page-header');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'processing']);

        $paid = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/payment', ['payment_status' => 'paid']);
        $paid->assertOK();
        $this->assertStringContainsString('order-changed', $paid->response()->getHeaderLine('HX-Trigger'));
        $paid->assertSee('data-payment-action="refunded"');
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'paid']);
    }

    public function testHtmxShippingSavesTrackingAndNote(): void
    {
        $order = (new OrderStatus())->change($this->order(), Status::Processing);

        $result = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/status', [
            'status'          => 'shipped',
            'tracking_number' => 'TRACK123',
            'note'            => 'Two boxes',
        ]);

        $result->assertOK();
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'shipped', 'tracking_number' => 'TRACK123']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'to_status' => 'shipped', 'note' => 'Two boxes']);
    }

    public function testHtmxRefusedChangeShowsTheErrorWithoutRefresh(): void
    {
        $order = $this->order();

        $result = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/status', ['status' => 'completed']);

        $result->assertOK();
        $this->assertSame('', $result->response()->getHeaderLine('HX-Trigger'));
        $result->assertSee('id="order-actions"');
        $result->assertSee('border-danger');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function testWithoutHtmxTheChangeRedirectsToTheDetail(): void
    {
        $order = $this->order();

        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/payment', ['payment_status' => 'paid']);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->assertSame(lang('Orders.admin.paymentChanged'), session()->getFlashdata('message'));
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => PaymentStatus::Paid->value]);
    }

    public function testCancellingNeedsAPostAndReturnsTheStock(): void
    {
        $variantId = $this->makeVariant('C-' . bin2hex(random_bytes(4)), 1000, ['track_stock' => 1, 'stock_on_hand' => 5]);
        $order     = $this->placeOrder([$variantId => 2]);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 3]);

        try {
            $this->actingAs($this->admin())->get('admin/orders/' . $order->id . '/status?status=cancelled');
            $this->fail('A GET must not change the status.');
        } catch (PageNotFoundException) {
            // Only POST has a route.
        }
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);

        $result = $this->htmxPost($this->admin(), 'admin/orders/' . $order->id . '/status', ['status' => 'cancelled']);

        $result->assertOK();
        $result->assertDontSee('data-status-action');
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->seeInDatabase('product_variants', ['id' => $variantId, 'stock_on_hand' => 5]);
    }

    public function testDetailNamesThePaymentMethodAndCountryAndLinksTheCustomer(): void
    {
        $order  = $this->order();
        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertSee('<td>' . esc($order->payment_method_name) . '</td>');
        $result->assertDontSee('<code>' . esc($order->payment_method_code) . '</code>');
        $result->assertSee(esc(CountryNames::name((string) $order->billing_address['country_code'], Locales::default())));
        $result->assertSee('href="' . url_to('admin-customer-show', $order->customer_id) . '"');
    }

    public function testCountryNameFallsBackToTheCode(): void
    {
        $this->assertSame('QX', CountryNames::name('qx', 'en'));
        $this->assertSame('', CountryNames::name('', 'en'));
        $this->assertSame('Slovakia', CountryNames::name('sk', 'en'));
    }

    private function actionsCard(TestResponse $result): string
    {
        $body = (string) $result->response()->getBody();
        $this->assertSame(1, preg_match('#<div class="card" id="order-actions".*?(?=<div class="card mt-3"|\z)#s', $body, $match));

        return $match[0];
    }

    /**
     * An htmx (not boosted) POST with a valid CSRF token.
     *
     * @param array<string, mixed> $data
     */
    private function htmxPost(User $user, string $uri, array $data = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        // A fresh response, as every real request gets: headers set by an
        // earlier request of the test would show up here otherwise.
        Services::resetSingle('response');

        $result = $this->actingAs($user)
            ->withSession([$tokenName => $hash])
            ->withHeaders(['HX-Request' => 'true'])
            ->post($uri, [...$data, $tokenName => $hash]);

        // The headers would stay for the next request of the test.
        $this->withHeaders();

        return $result;
    }

    private function order(): Order
    {
        static $sku = 0;
        $sku++;

        return $this->placeOrder([$this->makeVariant('X-' . $sku . '-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => 'jana@example.com']);
    }
}
