<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Config;

use IgniterShop\Returns\Cells\CustomerReturns;
use IgniterShop\Returns\Cells\OrderReturns;
use IgniterShop\Returns\Filters\ReturnsThrottle;
use IgniterShop\Returns\Jobs\ReturnsMailJob;
use IgniterShop\Returns\Libraries\ReturnsMailer;
use IgniterShop\Returns\Libraries\ReturnsSearchProvider;

/**
 * The domain's filter alias and queue job. Only `aliases` is returned for
 * Filters, never `globals` or `filters`; `jobHandlers` is a keyed array,
 * merged into the package default.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'returns-throttle' => ReturnsThrottle::class,
            ],
        ];
    }

    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return [
            'jobHandlers' => [
                ReturnsMailer::JOB => ReturnsMailJob::class,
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
                    'label'      => 'Returns.admin.withdrawals',
                    'route'      => 'admin-withdrawals',
                    'icon'       => 'arrow-back-up',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/withdrawals*',
                    'order'      => 40,
                ],
                [
                    'section'    => 'sales',
                    'label'      => 'Returns.admin.complaints',
                    'route'      => 'admin-complaints',
                    'icon'       => 'message-report',
                    'permission' => 'orders.manage',
                    'match'      => 'admin/complaints*',
                    'order'      => 50,
                ],
            ],
        ];
    }

    /**
     * Complaints and withdrawals in the admin search, see
     * IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => ReturnsSearchProvider::class, 'order' => 50]],
        ];
    }

    /**
     * Withdrawal and complaints on the order pages and the returns card of
     * the admin customer detail, see IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'orders.admin.show', 'cell' => OrderReturns::class . '::admin', 'order' => 20],
                ['slot' => 'orders.shop.show', 'cell' => OrderReturns::class . '::shop', 'order' => 20],
                ['slot' => 'customers.admin.show', 'cell' => CustomerReturns::class . '::admin', 'order' => 30],
            ],
        ];
    }
}
