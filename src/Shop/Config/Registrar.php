<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use IgniterShop\Shop\Filters\SearchThrottle;
use IgniterShop\Shop\Libraries\StorefrontProductSummaries;
use IgniterShop\Shop\Services\AboutSettings;
use IgniterShop\Shop\Services\HomeSettings;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Shop\Validation\ShopRules;

/**
 * The domain's admin menu entries, its validation rules, the settings
 * catalog:export carries and the product summaries it gives the cart and
 * the wishlist. Only lists and new keys are returned, so they are appended
 * to the defaults.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The cart's line photos and links come from the storefront catalogue
     * (see ProductSummaryProviderInterface).
     *
     * @return array{productSummaryProvider: class-string}
     */
    public static function Cart(): array
    {
        return ['productSummaryProvider' => StorefrontProductSummaries::class];
    }

    /**
     * The wishlist page's products come from the storefront catalogue.
     *
     * @return array{productSummaryProvider: class-string}
     */
    public static function Wishlist(): array
    {
        return ['productSummaryProvider' => StorefrontProductSummaries::class];
    }

    /**
     * The search throttle's alias. Only `aliases`, never `globals` or
     * `filters`; the filter is put on the search routes.
     *
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'search-throttle' => SearchThrottle::class,
            ],
        ];
    }

    /**
     * @return array{ruleSets: list<class-string>}
     */
    public static function Validation(): array
    {
        return [
            'ruleSets' => [
                ShopRules::class,
            ],
        ];
    }

    /**
     * The shop's identity, header menu, home and about page in
     * catalog:export (see IgniterShop\Catalog\Config\Catalog::$settings).
     *
     * @return array{settings: array<string, string>}
     */
    public static function Catalog(): array
    {
        $settings = [];

        foreach (ShopSettings::RULES as $field => $rules) {
            $settings['Shop.' . $field] = $rules;
        }

        $settings['Shop.menu'] = 'permit_empty|max_length[4000]|valid_menu';

        foreach (HomeSettings::ruleStrings() as $field => $rules) {
            $settings['Home.' . $field] = $rules;
        }

        foreach (AboutSettings::ruleStrings() as $field => $rules) {
            $settings['About.' . $field] = $rules;
        }

        // The sections hidden from each page, a list of section keys
        $settings['Home.hidden[]']  = 'in_list[' . implode(',', HomeSettings::hideableSections()) . ']';
        $settings['About.hidden[]'] = 'in_list[' . implode(',', AboutSettings::hideableSections()) . ']';

        return ['settings' => $settings];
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
                    'label'      => 'Shop.admin.menu',
                    'route'      => 'admin-shop-settings',
                    'icon'       => 'shopping-bag',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/shop*',
                    'order'      => 29,
                ],
                [
                    'section'    => 'content',
                    'label'      => 'Shop.homeAdmin.menu',
                    'route'      => 'admin-home-settings',
                    'icon'       => 'home',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/home-page*',
                    'order'      => 20,
                ],
                [
                    'section'    => 'content',
                    'label'      => 'Shop.aboutAdmin.menu',
                    'route'      => 'admin-about-settings',
                    'icon'       => 'info-circle',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/about-page*',
                    'order'      => 30,
                ],
                [
                    'section'    => 'content',
                    'label'      => 'Shop.menuAdmin.menu',
                    'route'      => 'admin-menu-settings',
                    'icon'       => 'menu-2',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/menu*',
                    'order'      => 40,
                ],
            ],
        ];
    }
}
