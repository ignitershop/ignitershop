<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Stock movements and the admin stock page
 * (IgniterShop\Catalog\Services\StockService). Overridable in .env with the
 * prefix `stock.`.
 */
class Stock extends BaseConfig
{
    /**
     * The "low stock" filter of the stock page shows tracked variants with
     * this many pieces or fewer. The seller's low-stock e-mail has its own
     * threshold (Orders::$lowStockThreshold).
     */
    public int $lowStockThreshold = 2;

    /**
     * Variants per page of the stock page.
     */
    public int $perPage = 50;

    /**
     * Movements shown on a variant's page.
     */
    public int $historyLimit = 50;

    /**
     * Movements shown in the summary on a product's page.
     */
    public int $productSummaryLimit = 10;

    /**
     * Where a movement's reference links to in the admin: reference type =>
     * route name taking the reference id. A type without a route (or with a
     * route that does not exist) is shown as plain text.
     *
     * @var array<string, string>
     */
    public array $referenceRoutes = [
        'order' => 'admin-order-show',
    ];

    /**
     * The longest lead time of a made-to-order variant, in working days.
     */
    public int $maxLeadTimeDays = 365;
}
