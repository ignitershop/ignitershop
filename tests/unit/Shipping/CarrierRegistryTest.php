<?php

declare(strict_types=1);

namespace Tests\Unit\Shipping;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use Config\ContentSecurityPolicy;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Data\ShipmentRequest;
use IgniterShop\Shipping\Drivers\FlatRate;
use IgniterShop\Shipping\Drivers\ManualCarrier;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Enums\CarrierFeature;
use IgniterShop\Shipping\Exceptions\CarrierException;
use IgniterShop\Shipping\Libraries\CarrierRegistry;
use Tests\Support\Drivers\SideEffectClass;
use Tests\Support\Shipping\FakeCarrier;
use Tests\Support\Shipping\FakeHomeDriver;

/**
 * @internal
 */
final class CarrierRegistryTest extends CIUnitTestCase
{
    public function testTheManualCarrierIsRegistered(): void
    {
        $registry = new CarrierRegistry();

        $this->assertInstanceOf(ManualCarrier::class, $registry->get('manual'));
        $this->assertInstanceOf(ManualCarrier::class, $registry->shipmentProvider('manual'));
        $this->assertNull($registry->pickupPointProvider('manual'));
        $this->assertNull($registry->get('unknown'));
        $this->assertSame('unknown', $registry->name('unknown'));
    }

    public function testOnlyUsableCarriersWithTheirOwnCodeAreUsed(): void
    {
        $config           = new ShippingConfig();
        $config->carriers = [
            'manual'  => ManualCarrier::class,
            'wrong'   => FakeCarrier::class,
            'other'   => SideEffectClass::class,
            'missing' => 'Nope\\Missing',
            'fake'    => FakeCarrier::class,
        ];
        $constructed = SideEffectClass::$constructed;

        $registry = new CarrierRegistry($config);

        $this->assertSame(['manual', 'fake'], array_keys($registry->all()));
        $this->assertSame($constructed, SideEffectClass::$constructed, 'A class that is not a carrier is never built.');
    }

    public function testDriversNameTheirCarrier(): void
    {
        $registry = new CarrierRegistry($this->config());
        $method   = new ShippingMethod();

        $method->injectRawData(['driver' => FakeHomeDriver::CODE]);
        $this->assertSame('fake', $registry->carrierCodeOf($method));
        $this->assertInstanceOf(FakeCarrier::class, $registry->forMethod($method));

        $method->injectRawData(['driver' => 'flat_rate']);
        $this->assertSame('manual', $registry->carrierCodeOf($method));

        $method->injectRawData(['driver' => 'pickup']);
        $this->assertNull($registry->carrierCodeOf($method));

        $method->injectRawData(['driver' => 'side_effect']);
        $this->assertNull($registry->carrierCodeOf($method));

        $method->injectRawData(['driver' => FlatRate::class]);
        $this->assertNull($registry->carrierCodeOf($method), 'A class name is not a driver code.');
    }

    public function testPickerOriginsAndScriptsAreFiltered(): void
    {
        $registry = new CarrierRegistry($this->config());

        $this->assertSame([
            'scriptSrc' => ['https://maps.fake-carrier.test'],
            'frameSrc'  => ['https://maps.fake-carrier.test'],
        ], $registry->contentSecurityPolicy());
        $this->assertSame(['js/fake-picker.js'], $registry->pickupScripts());
    }

    public function testTheContentSecurityPolicyTakesTheCarriersOrigins(): void
    {
        Factories::injectMock('config', ShippingConfig::class, $this->config());

        $policy = new ContentSecurityPolicy();

        $this->assertSame(['self', 'https://maps.fake-carrier.test'], $policy->scriptSrc);
        $this->assertSame(['self', 'https://maps.fake-carrier.test'], $policy->frameSrc);
        $this->assertNotContains("'unsafe-inline'", $policy->scriptSrc);
        $this->assertNotContains('http://insecure.fake-carrier.test', $policy->frameSrc);
    }

    public function testManualCarrier(): void
    {
        $carrier = new ManualCarrier();

        $this->assertTrue($carrier->supports(CarrierFeature::ManualTrackingNumber));
        $this->assertFalse($carrier->supports(CarrierFeature::Labels));
        $this->assertFalse($carrier->supports(CarrierFeature::Tracking));
        $this->assertTrue($carrier->isConfigured());

        $shipment = $carrier->createShipment($this->request('{"tracking_url":"https://tracking.example.com/{number}"}', ' 123 456 '));
        $this->assertSame('manual', $shipment->carrier);
        $this->assertSame('', $shipment->carrierShipmentId);
        $this->assertSame('123 456', $shipment->trackingNumber);
        $this->assertSame('https://tracking.example.com/123%20456', $shipment->trackingUrl);
        $this->assertFalse($shipment->labelAvailable);

        $this->assertNull($carrier->createShipment($this->request('{"tracking_url":"http://tracking.example.com/{number}"}', '1'))->trackingUrl);
        $this->assertNull($carrier->createShipment($this->request(null, '1'))->trackingUrl);

        $this->expectException(CarrierException::class);
        $carrier->createShipment($this->request(null, null));
    }

    private function config(): ShippingConfig
    {
        $config = new ShippingConfig();
        // The platform's carrier and the fake one, without any an add-on registers
        $config->carriers = ['manual' => ManualCarrier::class, FakeCarrier::CODE => FakeCarrier::class];
        $config->drivers += [FakeHomeDriver::CODE => FakeHomeDriver::class, 'side_effect' => SideEffectClass::class];

        return $config;
    }

    private function request(?string $config, ?string $trackingNumber): ShipmentRequest
    {
        $method = new ShippingMethod();
        $method->injectRawData(['code' => 'courier', 'driver' => 'flat_rate', 'config' => $config]);

        return new ShipmentRequest(
            method: $method,
            orderId: 1,
            orderNumber: '2026000001',
            locale: 'sk',
            email: 'jana@example.com',
            phone: null,
            billingAddress: ['name' => 'Jana Nováková'],
            shippingAddress: ['name' => 'Jana Nováková', 'street' => 'Main Street 1', 'city' => 'Springfield', 'zip' => '12345', 'country_code' => 'SK'],
            pickupPoint: null,
            totalGross: 1500,
            isPaid: false,
            paymentMethodCode: 'bank_transfer',
            items: [['weight_g' => 0, 'quantity' => 1]],
            trackingNumber: $trackingNumber,
        );
    }

    public function testPickupPointSnapshotRoundTrip(): void
    {
        $point = new PickupPoint('fake', 'A1', 'Point', 'Street 1', 'City', '12345', 'SK', PickupPoint::TYPE_BOX, ['locker' => 'L1']);

        $this->assertSame($point->toArray(), PickupPoint::fromArray($point->toArray())?->toArray());
        $this->assertSame('Street 1, 12345 City', $point->addressLine());
        $this->assertNull(PickupPoint::fromArray(['id' => 'A1']));
        $this->assertNull(PickupPoint::fromArray(null));
    }
}
