<?php

declare(strict_types=1);

namespace Tests\Support\Shipping;

use IgniterShop\Shipping\Contracts\PickupPointProviderInterface;
use IgniterShop\Shipping\Contracts\ShipmentProviderInterface;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Data\Shipment;
use IgniterShop\Shipping\Data\ShipmentRequest;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Enums\CarrierFeature;
use IgniterShop\Shipping\Exceptions\CarrierException;
use IgniterShop\Shipping\Exceptions\PickupPointException;

/**
 * A carrier for tests, built by the registry like any other (no
 * constructor arguments), so its behaviour lives in static properties;
 * reset() between tests.
 */
final class FakeCarrier implements ShipmentProviderInterface, PickupPointProviderInterface
{
    public const string CODE = 'fake';

    public static bool $configured = true;

    /**
     * Answers of status(), in order.
     *
     * @var list<ShipmentStatusUpdate>
     */
    public static array $statuses = [];

    /**
     * Every request createShipment() got.
     *
     * @var list<ShipmentRequest>
     */
    public static array $requests = [];

    /**
     * Carrier shipment ids of every labels() call.
     *
     * @var list<list<string>>
     */
    public static array $labelCalls = [];

    /**
     * When set, validatePoint() refuses every point with this message.
     */
    public static ?string $refusePoints = null;

    public static function reset(): void
    {
        self::$configured   = true;
        self::$statuses     = [];
        self::$requests     = [];
        self::$labelCalls   = [];
        self::$refusePoints = null;
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return 'Fake Express';
    }

    public function supports(CarrierFeature $feature): bool
    {
        return $feature !== CarrierFeature::ManualTrackingNumber;
    }

    public function isConfigured(): bool
    {
        return self::$configured;
    }

    public function createShipment(ShipmentRequest $request): Shipment
    {
        self::$requests[] = $request;
        $id               = 'F' . $request->orderNumber;

        return new Shipment(
            carrier: self::CODE,
            carrierShipmentId: $id,
            trackingNumber: 'TRK' . $request->orderNumber,
            trackingUrl: 'https://track.example.com/' . $id,
            labelAvailable: true,
            codGross: $request->paymentMethodCode === 'cash_on_delivery' && ! $request->isPaid ? $request->totalGross : 0,
            valueGross: $request->totalGross,
            weightGrams: $request->weightGrams(500),
        );
    }

    public function label(Shipment $shipment): string
    {
        self::$labelCalls[] = [$shipment->carrierShipmentId];

        return "%PDF-1.4\n%fake " . $shipment->carrierShipmentId . "\n";
    }

    public function labels(array $shipments): string
    {
        self::$labelCalls[] = array_map(static fn (Shipment $shipment): string => $shipment->carrierShipmentId, $shipments);

        return "%PDF-1.4\n%fake labels\n";
    }

    public function status(Shipment $shipment): ShipmentStatusUpdate
    {
        $status = array_shift(self::$statuses);

        if (! $status instanceof ShipmentStatusUpdate) {
            throw new CarrierException('No status queued.');
        }

        return $status;
    }

    public function contentSecurityPolicy(): array
    {
        return [
            'scriptSrc' => ['https://maps.fake-carrier.test', "'unsafe-inline'"],
            'frameSrc'  => ['https://maps.fake-carrier.test', 'http://insecure.fake-carrier.test'],
        ];
    }

    public function scripts(): array
    {
        return ['js/fake-picker.js', '../secret.js'];
    }

    public function picker(ShippingMethod $method, CartSummary $cart, ?PickupPoint $point, string $postUrl, string $locale): string
    {
        return '<div data-fake-picker data-url="' . esc($postUrl, 'attr') . '" data-chosen="' . ($point instanceof PickupPoint ? '1' : '0') . '"></div>';
    }

    public function validatePoint(ShippingMethod $method, array $input, CartSummary $cart, string $locale): PickupPoint
    {
        if (self::$refusePoints !== null) {
            throw new PickupPointException(self::$refusePoints);
        }

        if (($input['code'] ?? '') === '' || preg_match('/\A[A-Z0-9]{1,10}\z/', $input['code']) !== 1) {
            throw PickupPointException::invalid();
        }

        return new PickupPoint(self::CODE, $input['code'], 'Fake point ' . $input['code'], 'Fake 1', 'Springfield', '12345', 'SK', PickupPoint::TYPE_BOX, ['locker' => 'L' . $input['code']]);
    }
}
