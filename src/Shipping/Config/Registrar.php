<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Config;

use IgniterShop\Shipping\Libraries\PickupPointAssets;
use IgniterShop\Shipping\Libraries\ShippingMethodCoverage;

/**
 * Adds the domain to the admin sidebar, and the pickup point pickers of
 * the registered carriers to the Content-Security-Policy and the
 * storefront scripts.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The pickup point pickers' origins (IgniterShop\Core\Config\ContentSecurity).
     *
     * @return array{sourceProviders: list<array{class: class-string, order: int}>}
     */
    public static function ContentSecurity(): array
    {
        return [
            'sourceProviders' => [
                ['class' => PickupPointAssets::class, 'order' => 10],
            ],
        ];
    }

    /**
     * The pickup point pickers' scripts (IgniterShop\Core\Config\ShopLayout).
     *
     * @return array{scriptProviders: list<array{class: class-string, order: int}>}
     */
    public static function ShopLayout(): array
    {
        return [
            'scriptProviders' => [
                ['class' => PickupPointAssets::class, 'order' => 10],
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
                    'label'      => 'Shipping.admin.nav',
                    'route'      => 'admin-shipping-methods',
                    'icon'       => 'truck',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/shipping-methods*',
                    'order'      => 10,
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
                ['class' => ShippingMethodCoverage::class, 'order' => 50],
            ],
        ];
    }
}
