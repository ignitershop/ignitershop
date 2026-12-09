<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

use IgniterShop\Shipping\Data\Shipment;
use IgniterShop\Shipping\Data\ShipmentRequest;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Exceptions\CarrierException;

/**
 * A carrier that creates shipments (parcels) for orders. The Orders domain
 * stores what createShipment() returns in `shipments`, sets the order's
 * tracking from it, offers labels when the carrier supports
 * CarrierFeature::Labels and polls status() in `shipments:sync` when it
 * supports CarrierFeature::Tracking.
 *
 * Every failure is a CarrierException whose message is safe to show to
 * the staff (never a credential).
 */
interface ShipmentProviderInterface extends CarrierInterface
{
    /**
     * Whether the credentials the carrier needs are set, so shipments can
     * be created and labels and statuses fetched.
     */
    public function isConfigured(): bool;

    /**
     * @throws CarrierException when the shipment cannot be created
     */
    public function createShipment(ShipmentRequest $request): Shipment;

    /**
     * The label of one shipment as PDF bytes.
     *
     * @throws CarrierException
     */
    public function label(Shipment $shipment): string;

    /**
     * The labels of several shipments of this carrier as one PDF.
     *
     * @param non-empty-list<Shipment> $shipments
     *
     * @throws CarrierException
     */
    public function labels(array $shipments): string;

    /**
     * The shipment's current status, normalised.
     *
     * @throws CarrierException
     */
    public function status(Shipment $shipment): ShipmentStatusUpdate;
}
