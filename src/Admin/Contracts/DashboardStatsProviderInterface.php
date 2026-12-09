<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Contracts;

use IgniterShop\Admin\Data\DashboardOrder;

/**
 * The figures of the admin dashboard: sales KPIs, the revenue chart, top
 * products and the latest orders (shown to staff with orders.manage), and
 * low stock (staff with catalog.manage). The Admin domain only draws them;
 * the domain that owns the orders computes them.
 *
 * Registered in `IgniterShop\Admin\Config\Dashboard::$statsProvider` from
 * a domain's Registrar (the Orders domain does it). Without one the
 * dashboard shows only its notices and a welcome card.
 *
 * Money is in integer cents. Period keys are `today`, `last7` and
 * `last30` (labels: `Admin.dashboard.periods.<key>`).
 */
interface DashboardStatsProviderInterface
{
    /**
     * The aggregate figures, which the dashboard caches for
     * Dashboard::$cacheTtl seconds.
     *
     * @return array{kpis: array<string, array{orders: int, gross: int, net: int, average: int}>, unpaid: array{orders: int, gross: int}, toShip: int, revenueByDay: array<string, array{gross: int, orders: int}>, topProducts: list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>}
     */
    public function sales(): array;

    /**
     * The newest orders, always live.
     *
     * @return list<DashboardOrder>
     */
    public function latestOrders(): array;

    /**
     * Variants with few pieces left, fewest first, names in $locale.
     *
     * @return list<array{product_id: int, variant_id: int, sku: string, name: string, stock: int}>
     */
    public function lowStock(string $locale): array;

    /**
     * Pieces at or below which a variant counts as low on stock.
     */
    public function lowStockThreshold(): int;

    /**
     * Today in the shop's timezone (Ymd), part of the cache key so a new
     * day never shows yesterday's figures.
     */
    public function day(): string;
}
