<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Config;

use IgniterShop\Tax\Libraries\ZeroRatesNotice;

/**
 * The sidebar entry of the tax classes and the dashboard notice of a VAT
 * payer whose rates are all 0 %.
 *
 * @internal
 */
final class Registrar
{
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
                    'section'    => 'settings',
                    'label'      => 'Tax.admin.nav',
                    'route'      => 'admin-tax-classes',
                    'icon'       => 'receipt-tax',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/tax-classes*',
                    'order'      => 25,
                ],
            ],
        ];
    }

    /**
     * Registered with the Admin domain's Dashboard config.
     *
     * @return array{noticeProviders: list<class-string>}
     */
    public static function Dashboard(): array
    {
        return [
            'noticeProviders' => [ZeroRatesNotice::class],
        ];
    }
}
