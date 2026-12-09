<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * What the sales figures of the admin dashboard count (DashboardStats, the
 * Orders domain's DashboardStatsProviderInterface). Override in .env with
 * the `salesstats.` prefix (the class name in lower case), e.g. `salesstats.chartDays = 14`. How long the
 * dashboard caches them is IgniterShop\Admin\Config\Dashboard::$cacheTtl.
 */
class SalesStats extends BaseConfig
{
    /**
     * Payment methods paid by bank transfer: their pending orders are the
     * "unpaid bank transfers" and are not counted as ready to ship.
     *
     * @var list<string>
     */
    public array $bankTransferMethods = ['bank_transfer'];

    /**
     * Days shown in the revenue chart, today included.
     */
    public int $chartDays = 30;

    public int $lowStockLimit     = 10;
    public int $topProductsLimit  = 5;
    public int $latestOrdersLimit = 8;
}
