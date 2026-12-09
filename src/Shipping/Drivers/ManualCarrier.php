<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Drivers;

use IgniterShop\Shipping\Contracts\ShipmentProviderInterface;
use IgniterShop\Shipping\Data\Shipment;
use IgniterShop\Shipping\Data\ShipmentRequest;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Enums\CarrierFeature;
use IgniterShop\Shipping\Exceptions\CarrierException;

/**
 * A carrier without an API: the staff hand the parcel over themselves and
 * type its tracking number; the tracking link comes from the shipping
 * method's `config.tracking_url` template ({number}). No labels and no
 * status polling. FlatRate methods (a courier) use it, so any courier
 * works before its own carrier integration exists.
 */
class ManualCarrier implements ShipmentProviderInterface
{
    public const string CODE = 'manual';

    public function code(): string
    {
        return self::CODE;
    }

    public function name(): string
    {
        return lang('Shipping.carriers.manual');
    }

    public function supports(CarrierFeature $feature): bool
    {
        return in_array($feature, [CarrierFeature::HomeDelivery, CarrierFeature::ManualTrackingNumber], true);
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function createShipment(ShipmentRequest $request): Shipment
    {
        $number = trim((string) $request->trackingNumber);

        if (preg_match('/\A[A-Za-z0-9 ._\/-]{1,64}\z/', $number) !== 1) {
            throw new CarrierException(lang('Shipping.carriers.trackingNumberRequired'));
        }

        return new Shipment(
            carrier: self::CODE,
            carrierShipmentId: '',
            trackingNumber: $number,
            trackingUrl: self::trackingUrl($request->method->settings()['tracking_url'] ?? null, $number),
            labelAvailable: false,
            valueGross: $request->totalGross,
        );
    }

    public function label(Shipment $shipment): string
    {
        throw CarrierException::forUnsupported($this->name());
    }

    public function labels(array $shipments): string
    {
        throw CarrierException::forUnsupported($this->name());
    }

    public function status(Shipment $shipment): ShipmentStatusUpdate
    {
        throw CarrierException::forUnsupported($this->name());
    }

    /**
     * The link from a `{number}` template; null without a usable https
     * template.
     */
    public static function trackingUrl(mixed $template, string $number): ?string
    {
        if (! is_string($template) || ! str_contains($template, '{number}')) {
            return null;
        }

        $url = str_replace('{number}', rawurlencode($number), $template);

        return filter_var($url, FILTER_VALIDATE_URL) !== false && str_starts_with(strtolower($url), 'https://') ? $url : null;
    }
}
