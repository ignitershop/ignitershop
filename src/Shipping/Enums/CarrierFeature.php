<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Enums;

/**
 * What a carrier can do, so screens and jobs ask instead of knowing
 * carriers by name.
 */
enum CarrierFeature: string
{
    /**
     * The customer picks a pickup point (PickupPointProviderInterface).
     */
    case PickupPoints = 'pickup_points';

    /**
     * Delivery to the shipping address.
     */
    case HomeDelivery = 'home_delivery';

    /**
     * The carrier collects the order total on delivery.
     */
    case CashOnDelivery = 'cash_on_delivery';

    /**
     * ShipmentProviderInterface::label() and labels() return PDFs.
     */
    case Labels = 'labels';

    /**
     * ShipmentProviderInterface::status() reports the shipment's status;
     * shipments:sync polls it.
     */
    case Tracking = 'tracking';

    /**
     * No API: the staff type the tracking number when they create the
     * shipment.
     */
    case ManualTrackingNumber = 'manual_tracking_number';
}
