<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Controllers;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Admin\Config\Dashboard;
use IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface;
use IgniterShop\Admin\Contracts\DashboardStatsProviderInterface;
use IgniterShop\Admin\Data\DashboardNotice;
use IgniterShop\Admin\Libraries\RevenueChart;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\OrderedList;

/**
 * The admin home: sales KPIs, revenue chart, top products and latest orders
 * for staff with orders.manage, low stock for staff with catalog.manage,
 * all from the registered stats provider (Dashboard::$statsProvider).
 */
class DashboardController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    public function index(): string
    {
        $user      = auth()->user();
        $stats     = $this->statsProvider();
        $canOrders = $stats instanceof DashboardStatsProviderInterface && $user instanceof User && $user->can('orders.manage');
        $canStock  = $stats instanceof DashboardStatsProviderInterface && $user instanceof User && $user->can('catalog.manage');
        $data      = ['sales' => null, 'chart' => null, 'lowStock' => null, 'threshold' => 0, 'notices' => $user instanceof User ? $this->notices($user) : []];

        if ($canOrders) {
            $sales = $this->cachedSales($stats);

            $data['sales'] = [...$sales, 'latestOrders' => $stats->latestOrders()];
            $data['chart'] = (new RevenueChart($sales['revenueByDay']))->layout();
        }

        if ($canStock) {
            $data['lowStock']  = $stats->lowStock($this->request->getLocale());
            $data['threshold'] = $stats->lowStockThreshold();
        }

        return view('IgniterShop\Admin\Views\Admin\dashboard', $data);
    }

    private function statsProvider(): ?DashboardStatsProviderInterface
    {
        $class    = config(Dashboard::class)->statsProvider;
        $provider = $class === null ? null : new $class();

        return $provider instanceof DashboardStatsProviderInterface ? $provider : null;
    }

    /**
     * Notices of the registered providers (Dashboard::$noticeProviders).
     *
     * @return list<DashboardNotice>
     */
    private function notices(User $user): array
    {
        $notices = [];

        foreach (OrderedList::classes(config(Dashboard::class)->noticeProviders) as $class) {
            $provider = new $class();

            if ($provider instanceof DashboardNoticeProviderInterface) {
                array_push($notices, ...$provider->notices($user));
            }
        }

        return $notices;
    }

    /**
     * The aggregate queries, cached for Dashboard::$cacheTtl seconds. The
     * key carries the date, so a new day never shows yesterday's figures.
     *
     * @return array{kpis: array<string, array{orders: int, gross: int, net: int, average: int}>, unpaid: array{orders: int, gross: int}, toShip: int, revenueByDay: array<string, array{gross: int, orders: int}>, topProducts: list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>}
     */
    private function cachedSales(DashboardStatsProviderInterface $stats): array
    {
        $ttl = config(Dashboard::class)->cacheTtl;

        if ($ttl <= 0) {
            return $stats->sales();
        }

        $key    = 'admin_dashboard_' . $stats->day();
        $cached = cache($key);

        if (is_array($cached)) {
            /** @var array{kpis: array<string, array{orders: int, gross: int, net: int, average: int}>, unpaid: array{orders: int, gross: int}, toShip: int, revenueByDay: array<string, array{gross: int, orders: int}>, topProducts: list<array{sku: string, name: string, variant: string|null, quantity: int, gross: int}>} $cached */
            return $cached;
        }

        $sales = $stats->sales();
        cache()->save($key, $sales, $ttl);

        return $sales;
    }
}
