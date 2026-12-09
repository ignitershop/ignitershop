<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Returns\Services\WithdrawalService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Locales;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use Tests\Support\Returns\ReturnsFixtures;

/**
 * Refunds through the gateway from the admin: the order detail and a
 * withdrawal.
 *
 * @internal
 */
final class AdminOnlineRefundsTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OnlineGatewayFixtures;
    use OrderFixtures;
    use ReturnsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
        $this->useEncryptionKey();
        $this->enableOnlineGateway();
    }

    protected function tearDown(): void
    {
        $this->forgetOnlineGateway();
        $this->restoreEncryptionKey();

        parent::tearDown();
    }

    public function testTheOrderDetailListsTheTransactionsWithARefundForm(): void
    {
        $order = $this->paidOrder();

        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertOK();
        $result->assertSee('data-online-payments');
        $result->assertSee($this->transId);
        $result->assertSee('data-refund-form');
    }

    public function testAPartialRefundFromTheOrderDetail(): void
    {
        $order   = $this->paidOrder();
        $payment = (new OnlinePayments())->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefunds();
        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'amount' => '2,50', 'note' => 'Goodwill', 'confirm' => '1']);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->assertSame(250, $this->gateway->lastData()['amount']);
        $this->seeInDatabase('payment_transactions', ['order_id' => $order->id, 'type' => 'refund', 'amount' => 250, 'status' => 'refunded', 'note' => 'Goodwill']);
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'paid']);
    }

    public function testARefundNeedsTheConfirmationAndAValidAmount(): void
    {
        $order   = $this->paidOrder();
        $payment = (new OnlinePayments())->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);
        $before = count($this->gateway->requests);

        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'amount' => '1'])->assertRedirect();
        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'amount' => 'abc', 'confirm' => '1'])->assertRedirect();

        $this->assertCount($before, $this->gateway->requests);
        $this->seeNumRecords(0, 'payment_transactions', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testStaffWithoutOrdersManageCannotRefund(): void
    {
        $order   = $this->paidOrder();
        $payment = (new OnlinePayments())->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);
        $staff = $this->makeUser();
        $staff->addPermission('admin.access');

        $this->postAs($staff, 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'confirm' => '1'])->assertRedirect();

        $this->seeNumRecords(0, 'payment_transactions', ['order_id' => $order->id, 'type' => 'refund']);
    }

    public function testARefundWithAnUnknownResultIsSettledFromTheOrderDetail(): void
    {
        $order   = $this->paidOrder();
        $payment = (new OnlinePayments())->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefundTimesOut();
        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'amount' => '2,50', 'confirm' => '1']);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $result->assertSessionHas('errors', ['amount' => lang('Orders.refund.unknown')]);
        $refundId = (int) $this->grabFromDatabase('payment_transactions', 'id', ['order_id' => $order->id, 'type' => 'refund', 'status' => 'pending']);

        $page = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $page->assertSee('data-refund-resolve="' . $refundId . '"');

        // Without the confirmation nothing changes.
        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refunds/' . $refundId . '/resolve', ['outcome' => 'refunded'])->assertRedirect();
        $this->seeInDatabase('payment_transactions', ['id' => $refundId, 'status' => 'pending']);

        $result = $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refunds/' . $refundId . '/resolve', ['outcome' => 'refunded', 'confirm' => '1']);

        $result->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeInDatabase('payment_transactions', ['id' => $refundId, 'status' => 'refunded']);
        $this->seeInDatabase('audit_logs', ['action' => 'order.refundResolved', 'subject_id' => $order->id]);
    }

    public function testStaffWithoutOrdersManageCannotSettleARefund(): void
    {
        $order   = $this->paidOrder();
        $payment = (new OnlinePayments())->primaryPayment($order);
        $this->assertInstanceOf(PaymentTransaction::class, $payment);

        $this->gatewayRefundTimesOut();
        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/refund', ['transaction_id' => (string) $payment->id, 'confirm' => '1']);
        $refundId = (int) $this->grabFromDatabase('payment_transactions', 'id', ['order_id' => $order->id, 'type' => 'refund']);
        $staff    = $this->makeUser();
        $staff->addPermission('admin.access');

        $this->postAs($staff, 'admin/orders/' . $order->id . '/refunds/' . $refundId . '/resolve', ['outcome' => 'failed', 'confirm' => '1'])->assertRedirect();

        $this->seeInDatabase('payment_transactions', ['id' => $refundId, 'status' => 'pending']);
    }

    public function testAWithdrawalOfAnOnlineOrderRefundsThroughTheGatewayWithoutAnIban(): void
    {
        $order  = $this->paidOrder();
        $itemId = (int) $this->grabFromDatabase('order_items', 'id', ['order_id' => $order->id]);
        $this->assertFalse((new WithdrawalService())->needsIban($order));
        $withdrawal = (new WithdrawalService())->submit($order, [$itemId => 1], null, null, true, '203.0.113.7', Locales::default());

        $page = $this->actingAs($this->admin())->get('admin/withdrawals/' . $withdrawal->id);
        $page->assertSee('data-gateway-refund');
        $page->assertSee(format_money(1000));

        $this->gatewayRefunds();
        $result = $this->postAs($this->admin(), 'admin/withdrawals/' . $withdrawal->id . '/refund', ['amount' => '14,90', 'confirm' => '1']);

        $result->assertRedirectTo(url_to('admin-withdrawal-show', $withdrawal->id));
        $this->seeInDatabase('payment_transactions', ['order_id' => $order->id, 'type' => 'refund', 'amount' => 1490, 'status' => 'refunded']);
        // Everything paid came back: the order is refunded (credit note by Invoices).
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'refunded']);
    }

    private function paidOrder(): Order
    {
        $order = $this->placeOrder([$this->makeVariant('R-' . bin2hex(random_bytes(3)), 1000) => 1], ['paymentMethodCode' => 'online']);
        $this->assertSame(1490, $order->total_gross);

        $this->gatewayCreates();
        (new OnlinePayments())->begin($order, 'https://shop.example/payments/return/' . $order->public_id);
        $this->gatewayReports($order, 'PAID');
        (new OnlinePayments())->handleNotification('online', new GatewayNotification('192.0.2.10', $this->notification()));

        $order = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $order);
        $this->assertTrue($order->isPaid());

        return $order;
    }
}
