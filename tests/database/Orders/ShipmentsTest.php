<?php

declare(strict_types=1);

namespace Tests\Database\Orders;

use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Entities\OrderShipment;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\ShipmentModel;
use IgniterShop\Orders\Services\OrderStatus;
use IgniterShop\Orders\Services\Shipments;
use IgniterShop\Orders\Services\Tracking;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Enums\ShipmentStatus;
use IgniterShop\Shipping\Exceptions\CarrierException;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use Tests\Support\Shipping\FakeCarrier;
use Tests\Support\Shipping\FakeCarrierFixtures;

/**
 * The carrier-agnostic shipments of orders, against a fake carrier, and
 * the manual carrier of courier methods.
 *
 * @internal
 */
final class ShipmentsTest extends DatabaseTestCase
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
        Time::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $this->tearDownFakeCarrier();

        parent::tearDown();
    }

    public function testCreatesTheShipmentFromTheOrdersSnapshot(): void
    {
        $order = $this->fakeOrder([$this->makeVariant('F-1', 1500, ['weight_g' => 300]) => 2, $this->makeVariant('F-2', 900) => 1]);

        $shipment = (new Shipments())->create($order);

        $request = FakeCarrier::$requests[0];
        $this->assertSame($order->number, $request->orderNumber);
        $this->assertSame('fake_pickup', $request->method->code);
        $this->assertInstanceOf(PickupPoint::class, $request->pickupPoint);
        $this->assertSame('LA1', $request->pickupPoint->meta('locker'));
        $this->assertNull($request->shippingAddress);
        $this->assertSame('Jana Nováková', $request->recipient()['name']);
        $this->assertSame(1100, $request->weightGrams(500));

        $this->assertSame('fake', $shipment->carrier);
        $this->assertSame('F' . $order->number, $shipment->carrier_shipment_id);
        $this->assertSame(ShipmentStatus::Created, $shipment->status());
        $this->assertFalse($shipment->is_final);
        $this->assertSame(1100, $shipment->weight_g);
        $this->seeInDatabase('orders', ['id' => $order->id, 'tracking_number' => 'TRK' . $order->number, 'tracking_url' => 'https://track.example.com/F' . $order->number]);
        $this->seeInDatabase('audit_logs', ['action' => 'order.shipment', 'subject_id' => $order->id]);
    }

    public function testRefusesAnUnconfiguredCarrierAndASecondShipment(): void
    {
        $order   = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $service = new Shipments();

        FakeCarrier::$configured = false;
        $this->assertCarrierFails(static fn () => $service->create($order));
        $this->assertSame([], FakeCarrier::$requests);

        FakeCarrier::$configured = true;
        $service->create($order);
        $this->assertCarrierFails(static fn () => $service->create($order));
        $this->assertCount(1, FakeCarrier::$requests);
    }

    public function testPersonalPickupHasNoCarrier(): void
    {
        $order = $this->placeOrder([$this->makeVariant('F-1', 1500) => 1], ['shippingMethodCode' => 'pickup']);

        $this->assertNull((new Shipments())->providerFor($order));
        $this->assertCarrierFails(static fn () => (new Shipments())->create($order));
    }

    public function testLabelsAreOneCarrierAtATime(): void
    {
        $service = new Shipments();
        $fake    = $service->create($this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]));
        $other   = $service->create($this->fakeOrder([$this->makeVariant('F-2', 1500) => 1], 'fake_home'));
        $manual  = $service->create($this->placeOrder([$this->makeVariant('C-1', 1500) => 1]), null, 'DPD 123');

        $this->assertStringStartsWith('%PDF', $service->label($fake));
        $this->assertStringStartsWith('%PDF', $service->labels([$fake, $other]));
        $this->assertSame([[$fake->carrier_shipment_id], [$fake->carrier_shipment_id, $other->carrier_shipment_id]], FakeCarrier::$labelCalls);
        $this->assertNotNull(model(ShipmentModel::class, false)->find($other->id)?->label_printed_at);

        $this->assertCarrierFails(static fn () => $service->labels([$fake, $manual]));
        $this->assertCarrierFails(static fn () => $service->label($manual));
    }

    public function testSyncMovesTheOrderAlong(): void
    {
        $order    = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $service  = new Shipments();
        $shipment = $service->create($order);

        FakeCarrier::$statuses = [
            new ShipmentStatusUpdate(ShipmentStatus::InTransit, 'T1', 'On the road to the depot', 'on the road', '2026-11-21 08:00:00'),
            new ShipmentStatusUpdate(ShipmentStatus::Delivered, 'D1', 'Delivered to the customer', 'delivered'),
        ];

        $service->sync($shipment);
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'shipped']);
        $this->seeInDatabase('order_status_history', ['order_id' => $order->id, 'to_status' => 'shipped', 'note' => 'Fake Express: on the road']);
        $this->seeInDatabase('shipments', ['id' => $shipment->id, 'status' => 'in_transit', 'raw_status_code' => 'T1', 'raw_status_text' => 'On the road to the depot', 'status_at' => '2026-11-21 08:00:00', 'is_final' => 0]);

        $service->sync($this->reload($shipment));
        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'completed']);
        $this->seeInDatabase('shipments', ['id' => $shipment->id, 'status' => 'delivered', 'is_final' => 1]);
    }

    public function testReturnedShipmentLeavesTheOrderToTheStaff(): void
    {
        $order    = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        $service  = new Shipments();
        $shipment = $service->create($order);

        FakeCarrier::$statuses = [new ShipmentStatusUpdate(ShipmentStatus::Returned, 'R', 'Returned to the sender')];
        $service->sync($shipment);

        $this->seeInDatabase('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->seeInDatabase('shipments', ['id' => $shipment->id, 'status' => 'returned', 'is_final' => 1]);
    }

    public function testSyncOpenSkipsCarriersThatCannotAnswer(): void
    {
        $service = new Shipments();
        $first   = $service->create($this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]));
        $service->create($this->fakeOrder([$this->makeVariant('F-2', 1500) => 1]));
        // A manual shipment is final from the start: nothing to poll.
        $manual = $service->create($this->placeOrder([$this->makeVariant('C-1', 1500) => 1]), null, 'DPD 123');
        $this->assertTrue($manual->is_final);

        FakeCarrier::$statuses = [new ShipmentStatusUpdate(ShipmentStatus::InTransit, 'T1', 'On the road')];
        $this->assertSame(['checked' => 1, 'failed' => 1, 'skipped' => 0], $service->syncOpen());

        // A carrier that is no longer registered is skipped, not failed.
        db_connect()->table('shipments')->where('id', $first->id)->update(['carrier' => 'gone', 'synced_at' => null]);
        FakeCarrier::$configured = false;
        $this->assertSame(['checked' => 0, 'failed' => 0, 'skipped' => 2], $service->syncOpen());
    }

    public function testManualCarrierTakesTheNumberAndTheMethodsTemplate(): void
    {
        db_connect()->table('shipping_methods')->where('code', 'courier')->update(['config' => json_encode(['tracking_url' => 'https://tracking.example.com/?parcel={number}'], JSON_UNESCAPED_SLASHES)]);
        $order   = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $service = new Shipments();

        $this->assertCarrierFails(static fn () => $service->create($order));
        $this->assertCarrierFails(static fn () => $service->create($order, null, '<script>'));

        $shipment = $service->create($order, null, 'DPD 0123/45');

        $this->assertSame('manual', $shipment->carrier);
        $this->assertNull($shipment->carrier_shipment_id);
        $this->assertSame('DPD 0123/45', $shipment->displayNumber());
        $this->assertFalse($shipment->label_available);
        $this->seeInDatabase('orders', ['id' => $order->id, 'tracking_number' => 'DPD 0123/45', 'tracking_url' => 'https://tracking.example.com/?parcel=DPD%200123%2F45']);
        $this->assertCarrierFails(static fn () => $service->sync($shipment));
    }

    public function testTrackingTypedOnACourierOrderIsAManualShipment(): void
    {
        $order  = $this->placeOrder([$this->makeVariant('C-1', 1500) => 1]);
        $status = new OrderStatus();

        $order = (new Tracking())->save($order, 'TRK123456789', 'https://tracking.example.com/TRK123456789');
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'carrier' => 'manual', 'tracking_number' => 'TRK123456789', 'tracking_url' => 'https://tracking.example.com/TRK123456789', 'status' => 'created', 'is_final' => 1]);

        $order = $status->change($order, Status::Processing);
        $order = $status->change($order, Status::Shipped);
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'status' => 'in_transit']);
        $order = $status->change($order, Status::Completed);
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'status' => 'delivered']);

        $order = (new Tracking())->save($order, 'SK999');
        $this->seeInDatabase('shipments', ['order_id' => $order->id, 'tracking_number' => 'SK999', 'tracking_url' => null]);
        $this->seeNumRecords(1, 'shipments', ['order_id' => $order->id]);

        (new Tracking())->save($order, '');
        $this->dontSeeInDatabase('shipments', ['order_id' => $order->id]);
    }

    public function testTrackingLeavesCarrierShipmentsAlone(): void
    {
        $withShipment = $this->fakeOrder([$this->makeVariant('F-1', 1500) => 1]);
        (new Shipments())->create($withShipment);
        $withoutShipment = $this->fakeOrder([$this->makeVariant('F-2', 1500) => 1]);

        (new Tracking())->save($withShipment, 'OTHER1');
        (new Tracking())->save($withoutShipment, 'OTHER2');
        (new OrderStatus())->change($withShipment, Status::Cancelled);

        $this->seeInDatabase('shipments', ['order_id' => $withShipment->id, 'carrier' => 'fake', 'tracking_number' => 'TRK' . $withShipment->number, 'status' => 'created']);
        $this->dontSeeInDatabase('shipments', ['order_id' => $withoutShipment->id]);
    }

    private function reload(OrderShipment $shipment): OrderShipment
    {
        $fresh = model(ShipmentModel::class, false)->find($shipment->id);
        $this->assertInstanceOf(OrderShipment::class, $fresh);

        return $fresh;
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertCarrierFails(callable $call): void
    {
        try {
            $call();
        } catch (CarrierException $e) {
            $this->assertNotSame('', $e->getMessage());

            return;
        }

        $this->fail('CarrierException expected.');
    }
}
