<?php

declare(strict_types=1);

namespace IgniterShop\Account\Config;

use IgniterShop\Account\Cells\AdminCustomerActions;
use IgniterShop\Account\Cells\DashboardAddresses;
use IgniterShop\Account\Cells\GuestAccountCard;
use IgniterShop\Account\Filters\AccountThrottle;

/**
 * Adds the domain's filter alias. Only `aliases` is returned, never
 * `globals` or `filters`, so the app's global filters stay as they are;
 * the filter is put on the routes themselves.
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
                'account-throttle' => AccountThrottle::class,
            ],
        ];
    }

    /**
     * The GDPR export and erasure buttons on the admin customer detail and
     * the default addresses on the account dashboard and the guest's
     * "create an account" card on the order page, see
     * IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'customers.admin.actions', 'cell' => AdminCustomerActions::class . '::admin', 'order' => 10],
                ['slot' => 'orders.shop.show', 'cell' => GuestAccountCard::class . '::shop', 'order' => 30],
                ['slot' => 'account.dashboard', 'cell' => DashboardAddresses::class . '::dashboard', 'order' => 15],
            ],
        ];
    }
}
