<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\Database\BaseConnection;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;

/**
 * Which tracked variants a placed order took from above the low-stock
 * threshold (Orders::$lowStockThreshold) to at or below it.
 *
 * Only the crossing counts, so the seller hears about a variant once per
 * restock: later orders that sell it while it is already low report
 * nothing, and after a restock above the threshold the next crossing
 * reports it again. No state is stored.
 *
 * @internal
 */
final readonly class LowStockAlert
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private int $threshold;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, ?int $threshold = null)
    {
        $this->db        = $db ?? db_connect();
        $this->threshold = $threshold ?? config(OrdersConfig::class)->lowStockThreshold;
    }

    /**
     * @return list<array{sku: string, name: string, stock: int}>
     */
    public function crossedBy(Order $order): array
    {
        $rows = $this->db->table('order_items i')
            ->select('i.variant_id, i.name, i.variant_label, i.quantity, v.sku, v.stock_on_hand')
            ->join('product_variants v', 'v.id = i.variant_id')
            ->where('i.order_id', $order->id)
            ->where('i.stock_deducted', 1)
            ->where('v.track_stock', 1)
            ->orderBy('i.id', 'ASC')
            ->get()
            ->getResultArray();

        $byVariant = [];

        foreach ($rows as $row) {
            $id = (int) $row['variant_id'];

            if (! isset($byVariant[$id])) {
                $label          = trim((string) $row['variant_label']);
                $byVariant[$id] = [
                    'sku'   => (string) $row['sku'],
                    'name'  => $row['name'] . ($label !== '' ? ' (' . $label . ')' : ''),
                    'stock' => (int) $row['stock_on_hand'],
                    'taken' => 0,
                ];
            }

            $byVariant[$id]['taken'] += (int) $row['quantity'];
        }

        $low = [];

        foreach ($byVariant as $variant) {
            $before = $variant['stock'] + $variant['taken'];

            if ($before > $this->threshold && $variant['stock'] <= $this->threshold) {
                $low[] = ['sku' => $variant['sku'], 'name' => $variant['name'], 'stock' => $variant['stock']];
            }
        }

        return $low;
    }
}
