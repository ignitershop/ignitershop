<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;

/**
 * The pick list of several orders: their lines added up by SKU, so the
 * goods can be taken from the shelf in one round, with the orders each
 * line belongs to.
 *
 * @internal
 */
final class PickList
{
    /**
     * @param list<Order>                 $orders
     * @param array<int, list<OrderItem>> $itemsByOrder lines by order id
     *
     * @return list<array{sku: string, name: string, variant: string|null, quantity: int, orders: list<string>}> by SKU
     */
    public static function build(array $orders, array $itemsByOrder): array
    {
        $rows = [];

        foreach ($orders as $order) {
            foreach ($itemsByOrder[$order->id] ?? [] as $item) {
                // Prefixed: a numeric SKU would become an integer key.
                $sku = 'sku:' . $item->sku;

                $rows[$sku] ??= ['sku' => $item->sku, 'name' => $item->name, 'variant' => $item->variant_label, 'quantity' => 0, 'orders' => []];

                $rows[$sku]['quantity'] += $item->quantity;

                if (! in_array($order->number, $rows[$sku]['orders'], true)) {
                    $rows[$sku]['orders'][] = $order->number;
                }
            }
        }

        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a['sku'], $b['sku']));

        return $rows;
    }

    /**
     * Pieces on the whole list.
     *
     * @param list<array{quantity: int, ...}> $rows
     */
    public static function total(array $rows): int
    {
        return array_sum(array_map(static fn (array $row): int => $row['quantity'], $rows));
    }
}
