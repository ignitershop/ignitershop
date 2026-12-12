<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\Tracking;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Enums\ShipmentStatus;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Shipping\FakeCarrier;
use Tests\Support\Shipping\FakeCarrierFixtures;

/**
 * The shipment card on the admin order detail and the shipments list,
 * for any carrier.
 *
 * @internal
 */
final class AdminShipmentsTest extends AdminFeatureTestCase
{
    use CartFixtures;
    use FakeCarrierFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->setUpFakeCarrier();
        $this->withCartCookie(null);
    }

    protected function tearDown(): void
    {
        $this->tearDownFakeCarrier();

        parent::tearDown();
    }

    public function testTheCardFollowsTheCarrier(): void
    {
        $order = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $admin = $this->admin();

        $card = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $card->assertSee('data-shipment');
        $card->assertSee(lang('Orders.shipments.create', ['Fake Express']));
        $card->assertDontSee('id="shipment-tracking-number"');

        $this->postAs($admin, 'admin/orders/' . $order->id . '/shipment')->assertRedirectTo(url_to('admin-order-show', $order->id));
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'carrier' => 'fake', 'created_by' => $admin->id]);

        $card = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $card->assertSee('TRK' . $order->number);
        $card->assertSee('https://track.example.com/F' . $order->number);
        $card->assertSee(url_to('admin-shipment-label', $order->id));
        $card->assertSee(url_to('admin-shipment-sync', $order->id));

        FakeCarrier::$statuses = [new ShipmentStatusUpdate(ShipmentStatus::ReadyForPickup, 'RP', 'Waiting in the box', 'ready')];
        $sync                  = $this->postAs($admin, 'admin/orders/' . $order->id . '/shipment/sync');
        $sync->assertRedirectTo(url_to('admin-order-show', $order->id));
        $sync->assertSessionHas('message', lang('Orders.shipments.synced', ['Waiting in the box']));
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'shipped']);

        $label = $this->actingAs($admin)->get('admin/orders/' . $order->id . '/shipment/label');
        $label->assertOK();
        $this->assertSame('application/pdf', $label->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('fake-' . $order->number . '.pdf', $label->response()->getHeaderLine('Content-Disposition'));
    }

    public function testALabelLinkFromAnotherSiteIsRefused(): void
    {
        $order = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $admin = $this->admin();
        $this->postAs($admin, 'admin/orders/' . $order->id . '/shipment')->assertRedirectTo(url_to('admin-order-show', $order->id));
        $label = 'admin/orders/' . $order->id . '/shipment/label';

        foreach (['cross-site', 'same-site'] as $site) {
            $refused = $this->withHeaders(['Sec-Fetch-Site' => $site])->actingAs($admin)->get($label);
            $refused->assertStatus(403);
            $this->seeInDatabase('shipments', ['order_id' => $order->id, 'label_printed_at' => null]);
        }

        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin'])->actingAs($admin)->get($label)->assertOK();
        $this->dontSeeInDatabase('shipments', ['order_id' => $order->id, 'label_printed_at' => null]);
    }

    public function testShippingCreatesTheManualShipmentFromTheTrackingNumber(): void
    {
        $order = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $admin = $this->admin();

        // The card has no form of its own for a manual carrier: only a hint.
        $before = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $before->assertSee('data-shipment-manual-hint');
        $before->assertDontSee('id="shipment-tracking-number"');
        $before->assertDontSee(url_to('admin-shipment-create', $order->id));
        $this->dontSeeInDatabase('shipments', ['order_id' => $order->id]);

        (new OrderStatus())->change($order, Status::Processing);
        $this->postAs($admin, 'admin/orders/' . $order->id . '/status', ['status' => 'shipped', 'tracking_number' => 'DPD123']);

        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'shipped', 'tracking_number' => 'DPD123']);
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'carrier' => 'manual', 'tracking_number' => 'DPD123', 'status' => 'in_transit', 'is_final' => 1]);

        $card = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $card->assertSee('DPD123');
        $card->assertDontSee('data-shipment-manual-hint');
        $card->assertDontSee(url_to('admin-shipment-label', $order->id));
        $card->assertDontSee(url_to('admin-shipment-sync', $order->id));
    }

    public function testAnOrderShippedWithoutANumberPointsToTheTrackingCard(): void
    {
        $order = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $admin = $this->admin();
        $order = (new OrderStatus())->change($order, Status::Processing);
        (new OrderStatus())->change($order, Status::Shipped);

        $card = $this->actingAs($admin)->get('admin/orders/' . $order->id);
        $card->assertSee(lang('Orders.shipments.manualHintSent'));
        $card->assertDontSee(lang('Orders.shipments.manualHint'));
        $card->assertSee(lang('Orders.fields.tracking'));
    }

    public function testTheShipmentEndpointStillNeedsANumberForAManualCarrier(): void
    {
        $order = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $admin = $this->admin();

        $empty = $this->postAs($admin, 'admin/orders/' . $order->id . '/shipment', ['tracking_number' => '']);
        $empty->assertSessionHas('error', lang('Shipping.carriers.trackingNumberRequired'));
        $this->dontSeeInDatabase('shipments', ['order_id' => $order->id]);
    }

    public function testPersonalPickupHasNoCard(): void
    {
        $order = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1], ['shippingMethodCode' => 'pickup']);

        $this->actingAs($this->admin())->get('admin/orders/' . $order->id)->assertDontSee('data-shipment');
    }

    public function testListFiltersByCarrierAndStatus(): void
    {
        $fake   = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $manual = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $sent   = $this->fakeOrder([$this->makeVariant('F-2', 1500) => 1], 'fake_home');
        $admin  = $this->admin();
        $this->postAs($admin, 'admin/orders/' . $sent->id . '/shipment');

        $all = $this->actingAs($admin)->get('admin/orders/shipments');
        $all->assertOK();
        $all->assertSee($fake->number);
        $all->assertSee($manual->number);
        $all->assertSee($sent->number);
        $all->assertSee('<option value="fake"');

        $carrier = $this->actingAs($admin)->get('admin/orders/shipments?carrier=manual');
        $carrier->assertSee($manual->number);
        $carrier->assertDontSee($fake->number);

        $none = $this->actingAs($admin)->get('admin/orders/shipments?status=none');
        $none->assertSee($fake->number);
        $none->assertDontSee($sent->number);

        $created = $this->actingAs($admin)->get('admin/orders/shipments?status=created&carrier=evil');
        $created->assertSee($sent->number);
        $created->assertDontSee($fake->number);
    }

    public function testBulkLabelsAreForOneCarrier(): void
    {
        $first  = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $second = $this->fakeOrder([$this->makeVariant('F-2', 1500) => 1]);
        $manual = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $admin  = $this->admin();

        $created = $this->postAs($admin, 'admin/orders/shipments', ['action' => 'create', 'orders' => [(string) $first->id, (string) $second->id, (string) $manual->id]]);
        $created->assertRedirectTo(url_to('admin-shipments'));
        $created->assertSessionHas('message', lang('Orders.shipments.bulkCreated', [2]));
        $created->assertSessionHas('errors');
        $this->seeNumRecords(2, 'shipments', ['carrier' => 'fake']);

        // The manual shipment has no label, so only the fake ones print.
        (new Tracking())->save($manual, 'DPD123');
        $labels = $this->postAs($admin, 'admin/orders/shipments', ['action' => 'labels', 'orders' => [(string) $first->id, (string) $second->id, (string) $manual->id]]);
        $labels->assertOK();
        $this->assertStringContainsString('fake-labels-', $labels->response()->getHeaderLine('Content-Disposition'));
        $this->assertCount(2, FakeCarrier::$labelCalls[0]);

        $nothing = $this->postAs($admin, 'admin/orders/shipments', ['action' => 'labels', 'orders' => [(string) $manual->id]]);
        $nothing->assertSessionHas('error', lang('Orders.shipments.noLabels'));
    }

    public function testCustomersAndStaffWithoutThePermissionAreDenied(): void
    {
        $order = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);

        $this->postAs($this->userInGroup('customer'), 'admin/orders/' . $order->id . '/shipment')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->postAs($staff, 'admin/orders/' . $order->id . '/shipment')->assertRedirect();
        $this->actingAs($staff)->get('admin/orders/shipments')->assertRedirect();
        $this->postAs($staff, 'admin/orders/shipments', ['action' => 'create', 'orders' => [(string) $order->id]])->assertRedirect();

        $this->assertSame([], FakeCarrier::$requests);
        $this->dontSeeInDatabase('shipments', ['order_id' => $order->id]);
    }
}
