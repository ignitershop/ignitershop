<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Services\DashboardStats;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Payments\OnlineGatewayFixtures;
use Tests\Support\Settings\VatModeFixtures;

/**
 * @internal
 */
final class AdminOrdersTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use OnlineGatewayFixtures;
    use OrderFixtures;
    use VatModeFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->withCartCookie(null);
    }

    protected function tearDown(): void
    {
        $this->forgetVatMode();
        $this->forgetOnlineGateway();

        parent::tearDown();
    }

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/orders');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerAndStaffWithoutThePermissionAreDenied(): void
    {
        $order = $this->order();

        $this->actingAs($this->userInGroup('customer'))->get('admin/orders')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->actingAs($staff)->get('admin/orders/' . $order->id)->assertRedirect();

        $result = $this->postAs($staff, 'admin/orders/' . $order->id . '/status', ['status' => 'processing']);
        $result->assertRedirect();
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function testListFiltersAndSearches(): void
    {
        $first  = $this->order('jana@example.com');
        $second = $this->order('peter@example.com');
        (new OrderStatus())->markPaid($second);

        $result = $this->actingAs($this->admin())->get('admin/orders');
        $result->assertOK();
        $result->assertSee($first->number);
        $result->assertSee($second->number);
        $result->assertSee(lang('Orders.admin.nav'));

        $paid = $this->actingAs($this->admin())->get('admin/orders?payment_status=paid');
        $paid->assertSee($second->number);
        $paid->assertDontSee($first->number);

        $search = $this->actingAs($this->admin())->get('admin/orders?q=JANA@');
        $search->assertSee($first->number);
        $search->assertDontSee($second->number);

        $byNumber = $this->actingAs($this->admin())->get('admin/orders?q=' . $second->number);
        $byNumber->assertSee($second->number);
        $byNumber->assertDontSee($first->number);

        $this->actingAs($this->admin())->get('admin/orders?status=cancelled')->assertSee(lang('Orders.admin.empty'));
    }

    public function testSearchMatchesCustomerNameAndCompany(): void
    {
        $jana  = $this->order('jana@example.com');
        $peter = $this->placeOrder([$this->makeVariant('N-' . bin2hex(random_bytes(4)), 1000) => 1], [
            'email'       => 'peter@example.com',
            'firstName'   => 'Peter',
            'lastName'    => 'Horváth',
            'companyName' => 'Acme Tools Ltd',
        ]);

        $byName = $this->actingAs($this->admin())->get('admin/orders?q=' . rawurlencode('peter horv'));
        $byName->assertSee($peter->number);
        $byName->assertDontSee($jana->number);

        $byCompany = $this->actingAs($this->admin())->get('admin/orders?q=acme');
        $byCompany->assertSee($peter->number);
        $byCompany->assertDontSee($jana->number);

        $wildcard = $this->actingAs($this->admin())->get('admin/orders?q=%25');
        $wildcard->assertSee(lang('Orders.admin.empty'));
    }

    public function testLiveFilterAnswersHtmxWithTheTableOnly(): void
    {
        $first  = $this->order('jana@example.com');
        $second = $this->order('peter@example.com');
        (new OrderStatus())->markPaid($second);

        $fragment = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/orders?payment_status=paid');
        $this->withHeaders();

        $fragment->assertOK();
        $fragment->assertSee($second->number);
        $fragment->assertDontSee($first->number);
        $fragment->assertDontSee('id="order-filters"');
        $this->assertStringNotContainsString('<html', (string) $fragment->response()->getBody());

        $page = $this->actingAs($this->admin())->get('admin/orders?payment_status=paid');
        $page->assertOK();
        $this->assertStringContainsString('<html', (string) $page->response()->getBody());
        $page->assertSee('id="order-filters"');
        $page->assertSee('hx-target="#orders-table"');
        $page->assertSee($second->number);
        $page->assertDontSee($first->number);
    }

    public function testQuickFiltersShowCounts(): void
    {
        $this->order('jana@example.com');
        $this->order('eva@example.com');
        (new OrderStatus())->change($this->order('peter@example.com'), Status::Processing);

        $counts = model(OrderModel::class, false)->quickFilterCounts();

        // Bank transfers waiting for the money are neither to process, to ship nor shipped
        $this->assertSame(['toProcess' => 0, 'toShip' => 0, 'unpaid' => 3], $counts);
        $this->actingAs($this->admin())->get('admin/orders')->assertSee('data-quick-count>0<');
    }

    public function testToProcessAndToShipLeaveOutUnpaidPrepaidOrders(): void
    {
        $orders = [];

        for ($i = 0; $i < 5; $i++) {
            $orders[] = $this->order('buyer' . $i . '@example.com');
        }

        $db = db_connect();
        // 0: bank transfer, payment pending; 1: bank transfer, payment failed;
        // 2: bank transfer, paid; 3: cash on delivery, payment pending;
        // 4: bank transfer, authorized
        $db->table('orders')->where('id', $orders[1]->id)->update(['payment_status' => 'failed']);
        $db->table('orders')->where('id', $orders[2]->id)->update(['payment_status' => 'paid']);
        $db->table('orders')->where('id', $orders[3]->id)->update(['payment_method_code' => 'cash_on_delivery']);
        $db->table('orders')->where('id', $orders[4]->id)->update(['payment_status' => 'authorized']);

        $counts  = model(OrderModel::class, false)->quickFilterCounts();
        $process = $this->actingAs($this->admin())->get('admin/orders?quick=toProcess');
        $ship    = $this->actingAs($this->admin())->get('admin/orders?quick=toShip');

        // To process: only the pending payment is left out, a failed one stays for the staff
        $this->assertSame(4, $counts['toProcess']);
        $process->assertSee(lang('Orders.admin.total', [4]));
        $process->assertDontSee($orders[0]->number);

        foreach ([1, 2, 3, 4] as $i) {
            $process->assertSee($orders[$i]->number);
        }

        // To ship: neither a pending nor a failed prepaid payment
        $this->assertSame(3, $counts['toShip']);
        $this->assertSame($counts['toShip'], (new DashboardStats())->ordersToShip());
        $ship->assertSee(lang('Orders.admin.total', [3]));
        $ship->assertDontSee($orders[0]->number);
        $ship->assertDontSee($orders[1]->number);

        foreach ([2, 3, 4] as $i) {
            $ship->assertSee($orders[$i]->number);
        }
    }

    public function testAnUnpaidGatewayOrderIsNotListedAsToProcessOrToShip(): void
    {
        $this->enableOnlineGateway();
        $pending = $this->order('pending@example.com');
        $failed  = $this->order('failed@example.com');
        $paid    = $this->order('paid@example.com');

        $db = db_connect();
        $db->table('orders')->whereIn('id', [$pending->id, $failed->id, $paid->id])->update(['payment_method_code' => 'online']);
        $db->table('orders')->where('id', $failed->id)->update(['payment_status' => 'failed']);
        $db->table('orders')->where('id', $paid->id)->update(['payment_status' => 'paid']);

        $process = $this->actingAs($this->admin())->get('admin/orders?quick=toProcess');
        $process->assertDontSee($pending->number);
        $process->assertSee($failed->number);
        $process->assertSee($paid->number);

        $ship = $this->actingAs($this->admin())->get('admin/orders?quick=toShip');
        $ship->assertDontSee($pending->number);
        $ship->assertDontSee($failed->number);
        $ship->assertSee($paid->number);
    }

    public function testOrdersOfAnUnknownOrBrokenPaymentMethodStayListed(): void
    {
        $gone   = $this->order('gone@example.com');
        $broken = $this->order('broken@example.com');

        $db = db_connect();
        $db->table('payment_methods')->insert(['code' => 'broken', 'driver' => 'not-registered', 'fee_gross' => 0, 'is_active' => 1, 'position' => 9]);
        $db->table('orders')->where('id', $gone->id)->update(['payment_method_code' => 'no_such_method']);
        $db->table('orders')->where('id', $broken->id)->update(['payment_method_code' => 'broken']);

        foreach (['toProcess', 'toShip'] as $quick) {
            $list = $this->actingAs($this->admin())->get('admin/orders?quick=' . $quick);
            $list->assertSee($gone->number);
            $list->assertSee($broken->number);
        }
    }

    public function testDashboardCardsCountWhatTheirQuickFilterLists(): void
    {
        $orders = [];

        for ($i = 0; $i < 6; $i++) {
            $orders[] = $this->order('buyer' . $i . '@example.com');
        }

        $db = db_connect();
        $db->table('orders')->where('id', $orders[1]->id)->update(['payment_status' => 'paid']);
        $db->table('orders')->where('id', $orders[2]->id)->update(['status' => 'cancelled']);
        $db->table('orders')->where('id', $orders[3]->id)->update(['status' => 'processing', 'payment_method_code' => 'cash_on_delivery']);
        $db->table('orders')->where('id', $orders[4]->id)->update(['status' => 'shipped']);
        $db->table('orders')->where('id', $orders[5]->id)->update(['status' => 'processing', 'payment_status' => 'paid']);

        $stats  = new DashboardStats();
        $counts = model(OrderModel::class, false)->quickFilterCounts();

        // pending bank transfer (0), shipped unpaid (4); the cancelled one (2) is left out
        $this->assertSame(2, $stats->unpaidBankTransfers()['orders']);
        $this->assertSame($stats->unpaidBankTransfers()['orders'], $counts['unpaid']);
        // paid (1), cash on delivery (3), processing paid (5)
        $this->assertSame(3, $stats->ordersToShip());
        $this->assertSame($stats->ordersToShip(), $counts['toShip']);

        $admin = $this->admin();

        $dashboard = $this->actingAs($admin)->get('admin');
        $dashboard->assertSee('admin/orders?quick=unpaid');
        $dashboard->assertSee('admin/orders?quick=toShip');

        $unpaid = $this->actingAs($admin)->get('admin/orders?quick=unpaid');
        $unpaid->assertSee(lang('Orders.admin.total', [2]));
        $unpaid->assertSee($orders[0]->number);
        $unpaid->assertSee($orders[4]->number);
        $unpaid->assertDontSee($orders[2]->number);
        $unpaid->assertSee('<input type="hidden" name="quick" value="unpaid">');

        $toShip = $this->actingAs($admin)->get('admin/orders?quick=toShip');
        $toShip->assertSee(lang('Orders.admin.total', [3]));
        $toShip->assertSee($orders[3]->number);
        $toShip->assertDontSee($orders[0]->number);

        // The live search keeps the quick filter
        $search = $this->withHeaders(['HX-Request' => 'true'])->actingAs($admin)->get('admin/orders?quick=toShip&q=' . $orders[5]->number);
        $this->withHeaders();
        $search->assertSee($orders[5]->number);
        $search->assertDontSee($orders[1]->number);

        // An unknown quick filter is ignored
        $this->actingAs($admin)->get('admin/orders?quick=drop')->assertSee(lang('Orders.admin.total', [6]));
    }

    public function testDetailShowsItemsTotalsAndHistory(): void
    {
        $this->sellerIsVatPayer();
        $order = $this->order();

        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertOK();
        $result->assertSee('Produkt A-');
        $result->assertSee('jana@example.com');
        $result->assertSee(format_percent('23.00'));
        $result->assertDontSee('23.00');
        $result->assertSee(lang('Orders.payment.details.reference'));
        $result->assertSee(lang('Orders.admin.transitions.processing'));
        $result->assertSee(lang('Orders.fields.vat_included'));
        $result->assertSee('data-vat-breakdown');
        $result->assertDontSee('data-not-vat-payer');
    }

    public function testDetailShowsThePaymentFeeOnlyWhenThereIsOne(): void
    {
        $order = $this->order();

        $free = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $free->assertOK();
        $free->assertDontSee(lang('Orders.fields.payment_fee'));

        db_connect()->table('orders')->where('id', $order->id)->update(['payment_fee_gross' => 150]);

        $paid = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);
        $paid->assertSee(lang('Orders.fields.payment_fee'));
        $paid->assertSee(format_money(150));
    }

    public function testDetailOfANonVatPayerOrderShowsNoVat(): void
    {
        $this->sellerIsVatPayer(false);
        $order = $this->order();

        // Becoming a VAT payer later does not change the order.
        $this->sellerIsVatPayer();
        $result = $this->actingAs($this->admin())->get('admin/orders/' . $order->id);

        $result->assertOK();
        $result->assertSee('Produkt A-');
        $result->assertSee(lang('Orders.notVatPayer'));
        $result->assertDontSee(lang('Orders.fields.vat_included'));
        $result->assertDontSee(lang('Orders.fields.vat_rate'));
        $result->assertDontSee('data-vat-breakdown');
    }

    public function testChangesStatusAndPayment(): void
    {
        $order = $this->order();
        $admin = $this->admin();

        $this->postAs($admin, 'admin/orders/' . $order->id . '/status', ['status' => 'processing', 'note' => 'Packing'])
            ->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'processing']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'to_status' => 'processing', 'note' => 'Packing', 'user_id' => $admin->id]);

        $this->postAs($admin, 'admin/orders/' . $order->id . '/payment', ['payment_status' => 'paid']);
        $this->seeInDatabase('orders', ['id' => $order->id, 'payment_status' => 'paid']);
        $this->seeInDatabase('payments', ['order_id' => $order->id, 'status' => 'paid']);
    }

    public function testRefusesAnInvalidChange(): void
    {
        $order = $this->order();

        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/status', ['status' => 'completed'])->assertRedirect();
        $this->assertIsArray(session()->getFlashdata('errors'));

        $this->postAs($this->admin(), 'admin/orders/' . $order->id . '/status', ['status' => 'teleported'])->assertRedirect();
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    private function order(string $email = 'jana@example.com'): Order
    {
        static $sku = 0;
        $sku++;

        return $this->placeOrder([$this->makeVariant('A-' . $sku . '-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => $email]);
    }
}
