<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Config;

use IgniterShop\Payments\Libraries\BankAccountNotice;
use IgniterShop\Payments\Libraries\GatewayContentSecurity;
use IgniterShop\Payments\Libraries\PaymentMethodCoverage;

/**
 * Adds the domain to the admin sidebar, the origins of the registered
 * gateways to the Content-Security-Policy, and the dashboard notice of a
 * bank transfer without an account.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The gateways' origins (IgniterShop\Core\Config\ContentSecurity).
     *
     * @return array{sourceProviders: list<array{class: class-string, order: int}>}
     */
    public static function ContentSecurity(): array
    {
        return [
            'sourceProviders' => [
                ['class' => GatewayContentSecurity::class, 'order' => 15],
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
                    'section'    => 'settings',
                    'label'      => 'Payments.admin.nav',
                    'route'      => 'admin-payment-methods',
                    'icon'       => 'credit-card',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/payment-methods*',
                    'order'      => 20,
                ],
            ],
        ];
    }

    /**
     * What the Languages domain reports as missing translations.
     *
     * @return array{coverageProviders: list<array{class: class-string, order: int}>}
     */
    public static function Languages(): array
    {
        return [
            'coverageProviders' => [
                ['class' => PaymentMethodCoverage::class, 'order' => 40],
            ],
        ];
    }

    /**
     * The dashboard notice of a bank transfer without an IBAN.
     *
     * @return array{noticeProviders: list<class-string>}
     */
    public static function Dashboard(): array
    {
        return [
            'noticeProviders' => [BankAccountNotice::class],
        ];
    }
}
