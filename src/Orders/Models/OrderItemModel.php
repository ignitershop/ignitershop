<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Models;

use CodeIgniter\Model;
use IgniterShop\Orders\Entities\OrderItem;

class OrderItemModel extends Model
{
    protected $table          = 'order_items';
    protected $primaryKey     = 'id';
    protected $returnType     = OrderItem::class;
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_id',
        'variant_id',
        'sku',
        'name',
        'variant_label',
        'unit_price_gross',
        'quantity',
        'vat_rate',
        'line_total_gross',
        'line_vat',
        'discount_gross',
        'stock_deducted',
        'is_made_to_measure',
        'lead_time_days',
        'personalization',
        'inquiry_id',
    ];

    /**
     * @return list<OrderItem>
     */
    public function forOrder(int $orderId): array
    {
        /** @var list<OrderItem> $items */
        $items = $this->where('order_id', $orderId)->orderBy('id', 'ASC')->findAll();

        return $items;
    }

    /**
     * Lines of several orders, by order id.
     *
     * @param list<int> $orderIds
     *
     * @return array<int, list<OrderItem>>
     */
    public function forOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $byOrder = [];

        /** @var list<OrderItem> $items */
        $items = $this->whereIn('order_id', $orderIds)->orderBy('id', 'ASC')->findAll();

        foreach ($items as $item) {
            $byOrder[$item->order_id][] = $item;
        }

        return $byOrder;
    }
}
