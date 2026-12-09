<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\I18n\Time;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderShipment;
use IgniterShop\Orders\Exceptions\OrderException;
use IgniterShop\Orders\Libraries\ShipmentTransitions;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Orders\Models\ShipmentModel;
use IgniterShop\Shipping\Config\Shipping as ShippingConfig;
use IgniterShop\Shipping\Contracts\ShipmentProviderInterface;
use IgniterShop\Shipping\Data\ShipmentRequest;
use IgniterShop\Shipping\Data\ShipmentStatusUpdate;
use IgniterShop\Shipping\Drivers\ManualCarrier;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Enums\CarrierFeature;
use IgniterShop\Shipping\Enums\ShipmentStatus;
use IgniterShop\Shipping\Exceptions\CarrierException;
use IgniterShop\Shipping\Libraries\CarrierRegistry;
use IgniterShop\Shipping\Models\ShippingMethodModel;
use IgniterShop\Shipping\Services\ShippingService;
use Throwable;

/**
 * Shipments of orders with any carrier: create one through the order's
 * carrier, print labels, follow its status and move the order along
 * (shipped once the carrier has the parcel, completed once it is
 * delivered). Carriers are found through the order's shipping method
 * (its driver names the carrier) or, for an existing shipment, by the
 * carrier code stored with it.
 */
class Shipments
{
    private readonly CarrierRegistry $carriers;
    private readonly ShippingService $shipping;
    private readonly ShipmentModel $shipments;

    public function __construct(?CarrierRegistry $carriers = null, ?ShippingService $shipping = null)
    {
        $this->carriers  = $carriers ?? new CarrierRegistry();
        $this->shipping  = $shipping ?? new ShippingService();
        $this->shipments = model(ShipmentModel::class, false);
    }

    public function carriers(): CarrierRegistry
    {
        return $this->carriers;
    }

    /**
     * The carrier that ships the order, when it can create shipments.
     */
    public function providerFor(Order $order): ?ShipmentProviderInterface
    {
        $method = $this->shipping->method($order->shipping_method_code);
        $code   = $method instanceof ShippingMethod ? $this->carriers->carrierCodeOf($method) : null;

        return $code !== null ? $this->carriers->shipmentProvider($code) : null;
    }

    /**
     * The carrier of an existing shipment.
     */
    public function providerOf(OrderShipment $shipment): ?ShipmentProviderInterface
    {
        return $this->carriers->shipmentProvider($shipment->carrier);
    }

    public function shipmentOf(Order $order): ?OrderShipment
    {
        return $this->shipments->forOrder($order->id);
    }

    /**
     * Shipping method codes whose carrier creates shipments, by carrier
     * code.
     *
     * @return array<string, list<string>>
     */
    public function methodCodesByCarrier(): array
    {
        $codes = [];

        foreach (model(ShippingMethodModel::class, false)->findAll() as $method) {
            $carrier = $this->carriers->carrierCodeOf($method);

            if ($carrier !== null && $this->carriers->shipmentProvider($carrier) instanceof ShipmentProviderInterface) {
                $codes[$carrier][] = $method->code;
            }
        }

        return $codes;
    }

    /**
     * Creates the order's shipment with its carrier, stores it and sets
     * the order's tracking from it.
     *
     * @param int|null    $userId         the staff member, for the audit log
     * @param string|null $trackingNumber typed by the staff, for carriers without an API
     *
     * @throws CarrierException when the order cannot be sent or the carrier refuses it
     */
    public function create(Order $order, ?int $userId = null, ?string $trackingNumber = null): OrderShipment
    {
        $method   = $this->shipping->method($order->shipping_method_code);
        $provider = $this->providerFor($order);

        if (! $method instanceof ShippingMethod || ! $provider instanceof ShipmentProviderInterface) {
            throw new CarrierException(lang('Orders.shipments.noCarrier'));
        }

        if ($order->isCancelled()) {
            throw new CarrierException(lang('Orders.shipments.cancelled'));
        }

        if ($this->shipments->forOrder($order->id) instanceof OrderShipment) {
            throw new CarrierException(lang('Orders.shipments.exists'));
        }

        if (! $provider->isConfigured()) {
            throw CarrierException::forNotConfigured($provider->name());
        }

        $shipment = $provider->createShipment($this->request($order, $method, $trackingNumber));
        $tracks   = $provider->supports(CarrierFeature::Tracking);

        $id = $this->shipments->insert([
            'order_id'             => $order->id,
            'carrier'              => $provider->code(),
            'shipping_method_code' => $order->shipping_method_code,
            'carrier_shipment_id'  => $shipment->carrierShipmentId !== '' ? $shipment->carrierShipmentId : null,
            'tracking_number'      => $shipment->trackingNumber,
            'tracking_url'         => $shipment->trackingUrl,
            'status'               => ShipmentStatus::Created->value,
            // Nothing to poll without tracking.
            'is_final'        => $tracks ? 0 : 1,
            'cod_gross'       => $shipment->codGross,
            'value_gross'     => $shipment->valueGross,
            'weight_g'        => $shipment->weightGrams,
            'label_available' => $shipment->labelAvailable ? 1 : 0,
            'meta'            => $shipment->meta === [] ? null : json_encode($shipment->meta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by'      => $userId,
        ]);

        if ($id === false) {
            // The carrier has the shipment already; keep its id in the log
            // so it can be paired by hand.
            log_message('error', 'Shipment {shipment} ({carrier}) of order {order} could not be stored: {errors}', [
                'shipment' => $shipment->carrierShipmentId,
                'carrier'  => $provider->code(),
                'order'    => $order->number,
                'errors'   => implode(' ', $this->shipments->errors()),
            ]);

            throw new CarrierException(lang('Orders.shipments.notStored', [$shipment->displayNumber()]));
        }

        if ($shipment->trackingNumber !== null && $shipment->trackingNumber !== '') {
            try {
                (new Tracking())->save($order, $shipment->trackingNumber, $shipment->trackingUrl);
            } catch (OrderException) {
                // The shipment exists; the tracking can be entered by hand.
            }
        }

        (new AuditLogger())->log('order.shipment', 'order', $order->id, AuditLogger::diff([], [
            'carrier'             => $provider->code(),
            'carrier_shipment_id' => $shipment->carrierShipmentId,
            'tracking_number'     => (string) $shipment->trackingNumber,
            'cod_gross'           => $shipment->codGross,
            'weight_g'            => $shipment->weightGrams,
        ]), $userId);

        $stored = $this->shipments->find($id);
        assert($stored instanceof OrderShipment);

        return $stored;
    }

    /**
     * Keeps a manual shipment in step with the tracking typed on the order
     * (Tracking::save()): updates its number and link, removes it when the
     * number is cleared, and creates one when the order's carrier is the
     * manual one and it has no shipment yet. Shipments of carriers with an
     * API are theirs and stay as they are.
     */
    public function recordTracking(Order $order): void
    {
        $number   = trim((string) $order->tracking_number);
        $shipment = $this->shipments->forOrder($order->id);

        if ($shipment instanceof OrderShipment) {
            if ($shipment->carrier !== ManualCarrier::CODE) {
                return;
            }

            if ($number === '') {
                $this->shipments->delete($shipment->id);

                return;
            }

            $this->shipments->update($shipment->id, ['tracking_number' => $number, 'tracking_url' => $order->tracking_url]);

            return;
        }

        if ($number === '' || $this->providerFor($order)?->code() !== ManualCarrier::CODE) {
            return;
        }

        $this->shipments->insert([
            'order_id'             => $order->id,
            'carrier'              => ManualCarrier::CODE,
            'shipping_method_code' => $order->shipping_method_code,
            'tracking_number'      => $number,
            'tracking_url'         => $order->tracking_url,
            'status'               => ShipmentTransitions::manualStatus($order->status())->value,
            'status_at'            => Time::now()->toDateTimeString(),
            'is_final'             => 1,
            'value_gross'          => $order->total_gross,
            'label_available'      => 0,
        ]);
    }

    /**
     * A manual shipment follows its order's status (shipped → in transit,
     * completed → delivered, cancelled → cancelled); nobody else reports it.
     */
    public function followOrderStatus(Order $order): void
    {
        $shipment = $this->shipments->forOrder($order->id);

        if (! $shipment instanceof OrderShipment || $shipment->carrier !== ManualCarrier::CODE) {
            return;
        }

        $status = ShipmentTransitions::manualStatus($order->status());

        if ($status->value !== $shipment->status) {
            $this->shipments->update($shipment->id, ['status' => $status->value, 'status_at' => Time::now()->toDateTimeString()]);
        }
    }

    /**
     * The label PDF of a shipment; remembers when it was first printed.
     *
     * @throws CarrierException
     */
    public function label(OrderShipment $shipment): string
    {
        $pdf = $this->labelProvider($shipment->carrier)->label($shipment->toData());
        $this->markPrinted([$shipment]);

        return $pdf;
    }

    /**
     * One PDF with the labels of several shipments of one carrier.
     *
     * @param non-empty-list<OrderShipment> $shipments
     *
     * @throws CarrierException
     */
    public function labels(array $shipments): string
    {
        $carriers = array_values(array_unique(array_map(static fn (OrderShipment $shipment): string => $shipment->carrier, $shipments)));

        if (count($carriers) !== 1) {
            throw new CarrierException(lang('Orders.shipments.oneCarrier'));
        }

        $pdf = $this->labelProvider($carriers[0])->labels(array_map(static fn (OrderShipment $shipment) => $shipment->toData(), $shipments));
        $this->markPrinted($shipments);

        return $pdf;
    }

    /**
     * Asks the carrier for the shipment's status, stores it and moves the
     * order along (ShipmentTransitions). The order history note names the
     * carrier and its status.
     *
     * @throws CarrierException
     */
    public function sync(OrderShipment $shipment): ShipmentStatusUpdate
    {
        $provider = $this->providerOf($shipment);

        if (! $provider instanceof ShipmentProviderInterface || ! $provider->supports(CarrierFeature::Tracking)) {
            throw CarrierException::forUnsupported($this->carriers->name($shipment->carrier));
        }

        if (! $provider->isConfigured()) {
            throw CarrierException::forNotConfigured($provider->name());
        }

        $update = $provider->status($shipment->toData());
        $now    = Time::now();

        $this->shipments->update($shipment->id, [
            'status'          => $update->status->value,
            'raw_status_code' => $update->code !== '' ? mb_substr($update->code, 0, 32) : null,
            'raw_status_text' => mb_substr($update->text !== '' ? $update->text : $update->label, 0, 255),
            'status_at'       => self::time($update->occurredAt) ?? $now->toDateTimeString(),
            'is_final'        => $update->status->isFinal() ? 1 : 0,
            'synced_at'       => $now->toDateTimeString(),
        ]);

        $target = ShipmentTransitions::orderStatus($update->status);
        $order  = model(OrderModel::class, false)->find($shipment->order_id);

        if ($target !== null && $order instanceof Order) {
            $service = new OrderStatus();
            $note    = lang('Orders.shipments.historyNote', [$provider->name(), $update->historyLabel()], $order->locale);

            foreach (ShipmentTransitions::path($order->status(), $target) as $next) {
                $order = $service->change($order, $next, null, $note);
            }
        }

        return $update;
    }

    /**
     * Syncs every open shipment (not final, created within
     * `shipping.syncDays`) of carriers that track and are set up. One
     * failure does not stop the others.
     *
     * @return array{checked: int, failed: int, skipped: int}
     */
    public function syncOpen(): array
    {
        $result = ['checked' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($this->shipments->open(config(ShippingConfig::class)->syncDays) as $shipment) {
            $provider = $this->providerOf($shipment);

            if (! $provider instanceof ShipmentProviderInterface || ! $provider->supports(CarrierFeature::Tracking) || ! $provider->isConfigured()) {
                $result['skipped']++;

                continue;
            }

            try {
                $this->sync($shipment);
                $result['checked']++;
            } catch (Throwable $e) {
                $result['failed']++;
                log_message('warning', 'Sync of shipment {id} ({carrier}) failed: {message}', [
                    'id'      => $shipment->id,
                    'carrier' => $shipment->carrier,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * What the carrier gets to create the order's shipment, from the
     * order's snapshot and its lines' weights.
     */
    public function request(Order $order, ShippingMethod $method, ?string $trackingNumber = null): ShipmentRequest
    {
        $lines      = model(OrderItemModel::class, false)->forOrder($order->id);
        $variantIds = array_values(array_unique(array_filter(array_map(static fn ($item): ?int => $item->variant_id, $lines))));
        $weights    = [];

        if ($variantIds !== []) {
            $rows = db_connect()->table('product_variants')->select('id, weight_g')->whereIn('id', $variantIds)->get()->getResultArray();

            foreach ($rows as $row) {
                $weights[(int) $row['id']] = (int) $row['weight_g'];
            }
        }

        $items = [];

        foreach ($lines as $line) {
            $items[] = [
                'weight_g' => $line->variant_id !== null ? ($weights[$line->variant_id] ?? 0) : 0,
                'quantity' => (int) $line->quantity,
            ];
        }

        return new ShipmentRequest(
            method: $method,
            orderId: $order->id,
            orderNumber: $order->number,
            locale: $order->locale,
            email: $order->email,
            phone: $order->phone,
            billingAddress: self::strings($order->billing_address),
            shippingAddress: is_array($order->shipping_address) ? self::strings($order->shipping_address) : null,
            pickupPoint: $order->pickupPoint(),
            totalGross: $order->total_gross,
            isPaid: $order->isPaid(),
            paymentMethodCode: $order->payment_method_code,
            items: $items,
            trackingNumber: $trackingNumber,
        );
    }

    private function labelProvider(string $carrier): ShipmentProviderInterface
    {
        $provider = $this->carriers->shipmentProvider($carrier);

        if (! $provider instanceof ShipmentProviderInterface || ! $provider->supports(CarrierFeature::Labels)) {
            throw CarrierException::forUnsupported($this->carriers->name($carrier));
        }

        if (! $provider->isConfigured()) {
            throw CarrierException::forNotConfigured($provider->name());
        }

        return $provider;
    }

    /**
     * @param list<OrderShipment> $shipments
     */
    private function markPrinted(array $shipments): void
    {
        $ids = array_map(static fn (OrderShipment $shipment): int => $shipment->id, array_filter($shipments, static fn (OrderShipment $shipment): bool => $shipment->label_printed_at === null));

        if ($ids !== []) {
            $this->shipments->builder()->whereIn('id', array_values($ids))->update(['label_printed_at' => Time::now()->toDateTimeString()]);
        }
    }

    private static function time(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Time::parse($value)->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<array-key, mixed>|null $address
     *
     * @return array<string, string>
     */
    private static function strings(?array $address): array
    {
        $clean = [];

        foreach ($address ?? [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $clean[$key] = (string) $value;
            }
        }

        return $clean;
    }
}
