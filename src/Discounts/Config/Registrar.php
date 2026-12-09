<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Config;

use IgniterShop\Discounts\Libraries\DiscountCoverage;
use IgniterShop\Discounts\Libraries\DiscountProvider;
use IgniterShop\Discounts\Libraries\DiscountSearchProvider;

/**
 * Selects the domain's provider for the discount step of CartCalculator.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{discountProvider: class-string}
     */
    public static function Cart(): array
    {
        return [
            'discountProvider' => DiscountProvider::class,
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
                    'section'    => 'marketing',
                    'label'      => 'Discounts.admin.nav',
                    'route'      => 'admin-discounts',
                    'icon'       => 'discount',
                    'permission' => 'discounts.manage',
                    'match'      => 'admin/discounts*',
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
                ['class' => DiscountCoverage::class, 'order' => 20],
            ],
        ];
    }

    /**
     * Discounts in the admin search and its quick action, see
     * IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>, actions: list<array<string, int|string>>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => DiscountSearchProvider::class, 'order' => 70]],
            'actions'   => [
                ['label' => 'Discounts.admin.new', 'route' => 'admin-discount-new', 'icon' => 'plus', 'permission' => 'discounts.manage', 'order' => 30],
            ],
        ];
    }
}
