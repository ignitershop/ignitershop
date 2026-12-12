<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Cells;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderShipment;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Services\Shipments;
use IgniterShop\Shipping\Contracts\ShipmentProviderInterface;
use IgniterShop\Shipping\Enums\CarrierFeature;

/**
 * The shipment card of the admin order detail (rendered by the order
 * view, which orders.manage already guards), for any carrier.
 *
 * @internal
 */
final class ShipmentCard
{
    /**
     * The Shipment card of the admin order detail: the shipment with its
     * status, label and refresh, or the form that creates it; '' when the
     * order has neither a shipment nor a carrier that creates them.
     */
    public function admin(Order $order): string
    {
        $service  = new Shipments();
        $shipment = $service->shipmentOf($order);
        $provider = $shipment instanceof OrderShipment ? $service->providerOf($shipment) : $service->providerFor($order);

        if (! $shipment instanceof OrderShipment && ! $provider instanceof ShipmentProviderInterface) {
            return '';
        }

        $supports = static fn (CarrierFeature $feature): bool => $provider instanceof ShipmentProviderInterface && $provider->supports($feature);

        return view('IgniterShop\Orders\Views\Admin\_shipment', [
            'order'        => $order,
            'shipment'     => $shipment,
            'carrier'      => $shipment instanceof OrderShipment ? $service->carriers()->name($shipment->carrier) : (string) $provider?->name(),
            'configured'   => $provider instanceof ShipmentProviderInterface && $provider->isConfigured(),
            'canCreate'    => ! $order->isCancelled(),
            'sent'         => in_array($order->status(), [Status::Shipped, Status::Completed], true) && trim((string) $order->tracking_number) === '',
            'manualNumber' => $supports(CarrierFeature::ManualTrackingNumber),
            'canLabel'     => $shipment instanceof OrderShipment && $shipment->label_available && $supports(CarrierFeature::Labels),
            'canSync'      => $shipment instanceof OrderShipment && ! $shipment->is_final && $supports(CarrierFeature::Tracking),
        ], ['saveData' => false]);
    }
}
