<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use IgniterShop\Orders\Entities\OrderShipment;

/**
 * Written by IgniterShop\Orders\Services\Shipments only.
 */
class ShipmentModel extends Model
{
    protected $table          = 'shipments';
    protected $primaryKey     = 'id';
    protected $returnType     = OrderShipment::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'carrier',
        'shipping_method_code',
        'carrier_shipment_id',
        'tracking_number',
        'tracking_url',
        'status',
        'raw_status_code',
        'raw_status_text',
        'status_at',
        'is_final',
        'synced_at',
        'cod_gross',
        'value_gross',
        'weight_g',
        'label_available',
        'label_printed_at',
        'meta',
        'created_by',
    ];
    protected $validationRules = [
        'order_id'             => 'required|is_natural_no_zero',
        'carrier'              => 'required|alpha_dash|max_length[32]',
        'shipping_method_code' => 'required|max_length[64]',
        'carrier_shipment_id'  => 'permit_empty|max_length[64]|regex_match[/\A[A-Za-z0-9._\/-]+\z/]',
        'tracking_number'      => 'permit_empty|max_length[64]|regex_match[/\A[A-Za-z0-9 ._\/-]+\z/]',
        'tracking_url'         => 'permit_empty|max_length[500]|valid_url_strict[https]',
        'status'               => 'required|alpha_dash|max_length[20]',
        'raw_status_code'      => 'permit_empty|max_length[32]',
        'raw_status_text'      => 'permit_empty|max_length[255]',
        'cod_gross'            => 'permit_empty|is_natural',
        'value_gross'          => 'permit_empty|is_natural',
        'weight_g'             => 'permit_empty|is_natural',
    ];

    public function forOrder(int $orderId): ?OrderShipment
    {
        /** @var OrderShipment|null $shipment */
        $shipment = $this->where('order_id', $orderId)->first();

        return $shipment;
    }

    /**
     * Shipments by order id, for a list of orders.
     *
     * @param list<int> $orderIds
     *
     * @return array<int, OrderShipment>
     */
    public function forOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $shipments = [];

        foreach ($this->whereIn('order_id', $orderIds)->findAll() as $shipment) {
            $shipments[$shipment->order_id] = $shipment;
        }

        return $shipments;
    }

    /**
     * Shipments shipments:sync still follows: not final, created within
     * the given number of days, oldest sync first.
     *
     * @return list<OrderShipment>
     */
    public function open(int $days, int $limit = 500): array
    {
        /** @var list<OrderShipment> $shipments */
        $shipments = $this->where('is_final', 0)
            ->where('created_at >=', Time::now()->subDays($days)->toDateTimeString())
            ->orderBy('synced_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll($limit);

        return $shipments;
    }
}
