<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Entities;

use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;
use IgniterShop\Shipping\Data\Shipment;
use IgniterShop\Shipping\Enums\ShipmentStatus;

/**
 * The shipment (parcel) of an order, a row of `shipments`.
 *
 * @property string                     $carrier
 * @property string|null                $carrier_shipment_id
 * @property int                        $cod_gross
 * @property Time|null                  $created_at
 * @property int|null                   $created_by
 * @property int                        $id
 * @property bool                       $is_final
 * @property bool                       $label_available
 * @property Time|null                  $label_printed_at
 * @property array<string, string>|null $meta
 * @property int                        $order_id
 * @property string|null                $raw_status_code
 * @property string|null                $raw_status_text
 * @property string                     $shipping_method_code
 * @property string                     $status
 * @property Time|null                  $status_at
 * @property Time|null                  $synced_at
 * @property string|null                $tracking_number
 * @property string|null                $tracking_url
 * @property int                        $value_gross
 * @property int                        $weight_g
 */
class OrderShipment extends Entity
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id'              => 'int',
        'order_id'        => 'int',
        'cod_gross'       => 'int',
        'value_gross'     => 'int',
        'weight_g'        => 'int',
        'is_final'        => 'bool',
        'label_available' => 'bool',
        'meta'            => '?json-array',
        'created_by'      => '?int',
    ];

    /**
     * @var list<string>
     */
    protected $dates = ['status_at', 'synced_at', 'label_printed_at', 'created_at', 'updated_at'];

    public function status(): ShipmentStatus
    {
        return ShipmentStatus::tryFrom((string) $this->status) ?? ShipmentStatus::Unknown;
    }

    /**
     * The carrier's own status text, else the normalised status.
     */
    public function statusText(): string
    {
        $text = (string) $this->raw_status_text;

        return $text !== '' ? $text : $this->status()->label();
    }

    /**
     * @return array<string, string>
     */
    public function metaValues(): array
    {
        $meta   = $this->meta;
        $values = [];

        foreach (is_array($meta) ? $meta : [] as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $values[$key] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * The shipment as carriers see it (label(), status()).
     */
    public function toData(): Shipment
    {
        return new Shipment(
            carrier: $this->carrier,
            carrierShipmentId: (string) $this->carrier_shipment_id,
            trackingNumber: $this->tracking_number,
            trackingUrl: $this->tracking_url,
            labelAvailable: $this->label_available,
            codGross: $this->cod_gross,
            valueGross: $this->value_gross,
            weightGrams: $this->weight_g,
            meta: $this->metaValues(),
        );
    }

    public function displayNumber(): string
    {
        return $this->toData()->displayNumber();
    }
}
