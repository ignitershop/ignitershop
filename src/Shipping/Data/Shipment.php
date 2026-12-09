<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

/**
 * A shipment as the carrier sees it: what createShipment() returns, and
 * what label() and status() get back (rebuilt from the `shipments` row).
 */
final readonly class Shipment
{
    /**
     * @param string                $carrierShipmentId the carrier's id of the shipment, '' when it has none (manual)
     * @param int                   $codGross          amount the carrier collects, in minor units; 0 for none
     * @param int                   $valueGross        declared value, in minor units
     * @param array<string, string> $meta              carrier specific values (e.g. `display_number`, parcel numbers)
     */
    public function __construct(
        public string $carrier,
        public string $carrierShipmentId,
        public ?string $trackingNumber,
        public ?string $trackingUrl,
        public bool $labelAvailable,
        public int $codGross = 0,
        public int $valueGross = 0,
        public int $weightGrams = 0,
        public array $meta = [],
    ) {
    }

    /**
     * The number the staff see: the carrier's formatted number when it
     * gave one, else the tracking number, else its id.
     */
    public function displayNumber(): string
    {
        $display = $this->meta['display_number'] ?? '';

        if ($display !== '') {
            return $display;
        }

        return $this->trackingNumber ?? $this->carrierShipmentId;
    }
}
