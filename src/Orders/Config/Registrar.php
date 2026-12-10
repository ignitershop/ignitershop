<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Config;

use IgniterShop\Orders\Cells\AccountOrder;
use IgniterShop\Orders\Cells\CustomerPanels;
use IgniterShop\Orders\Jobs\OrderMailJob;
use IgniterShop\Orders\Jobs\SellerMailJob;
use IgniterShop\Orders\Libraries\CustomerOrderColumns;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Libraries\OrderSearchProvider;
use IgniterShop\Orders\Libraries\SellerMailer;
use IgniterShop\Orders\Services\DashboardStats;

/**
 * Registers the domain's queue jobs, admin menu and search entries and the
 * admin dashboard's figures. `jobHandlers` is a keyed array, so it is
 * merged into the package default instead of replacing it.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The admin dashboard's sales figures, latest orders and low stock.
     *
     * @return array{statsProvider: class-string}
     */
    public static function Dashboard(): array
    {
        return ['statsProvider' => DashboardStats::class];
    }

    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return [
            'jobHandlers' => [
                OrderMailer::JOB  => OrderMailJob::class,
                SellerMailer::JOB => SellerMailJob::class,
            ],
        ];
    }

    /**
     * Entries of the admin sidebar, see IgniterShop\Admin\Config\AdminMenu.
     *
     * @return array{items: list<array<string, int|string>>}
     */
    public static function AdminMenu(): array
    {
        return [
            'items' => [
                [
                    'section'    => 'sales',
                    'label'      => 'Orders.admin.nav',
                    'route'      => 'admin-orders',
                    'icon'       => 'shopping-cart',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/orders*',
                    'order'      => 10,
                ],
                [
                    'section'    => 'sales',
                    'label'      => 'Orders.shipments.title',
                    'route'      => 'admin-shipments',
                    'icon'       => 'truck-delivery',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/orders/shipments*',
                    'order'      => 20,
                ],
            ],
        ];
    }

    /**
     * Orders in the admin search, and the order list's quick filters as
     * quick actions, see IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>, actions: list<array{label: string, route: string, icon: string, permission: string, query: array<string, string>, order: int}>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => OrderSearchProvider::class, 'order' => 20]],
            'actions'   => [
                ['label' => 'Orders.quick.actions.toShip', 'route' => 'admin-orders', 'icon' => 'truck-delivery', 'permission' => 'orders.manage', 'query' => ['quick' => 'toShip'], 'order' => 40],
                ['label' => 'Orders.quick.actions.unpaid', 'route' => 'admin-orders', 'icon' => 'cash', 'permission' => 'orders.manage', 'query' => ['quick' => 'unpaid'], 'order' => 41],
            ],
        ];
    }

    /**
     * The orders and the accepted terms on the admin customer detail, and the
     * latest order on the account dashboard, see
     * IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'customers.admin.show', 'cell' => CustomerPanels::class . '::orders', 'order' => 10],
                ['slot' => 'customers.admin.consents', 'cell' => CustomerPanels::class . '::terms', 'order' => 10],
                ['slot' => 'account.dashboard', 'cell' => AccountOrder::class . '::dashboard', 'order' => 10],
            ],
        ];
    }

    /**
     * The order count and revenue in the admin customer list.
     *
     * @return array{listColumns: list<array{class: class-string, order: int}>}
     */
    public static function Customers(): array
    {
        return [
            'listColumns' => [['class' => CustomerOrderColumns::class, 'order' => 10]],
        ];
    }
}
