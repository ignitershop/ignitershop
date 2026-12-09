<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The admin sidebar. Each domain adds its own entries from its
 * Config/Registrar.php; `items` is a list, so the entries are appended:
 *
 *     public static function AdminMenu(): array
 *     {
 *         return ['items' => [[
 *             'section'    => 'sales',
 *             'label'      => 'Orders.admin.nav',    // language key
 *             'route'      => 'admin-orders',        // named route
 *             'icon'       => 'shopping-cart',       // Tabler icon (outline)
 *             'permission' => 'orders.manage',       // optional
 *             'match'      => 'admin/orders*',       // url_is() pattern
 *             'order'      => 10,                    // optional, within the section
 *         ]]];
 *     }
 *
 * An entry is shown when the user has its permission and its route exists,
 * so an entry whose route is missing simply drops out. When several patterns match the
 * current page, the longest one marks its entry active.
 */
class AdminMenu extends BaseConfig
{
    /**
     * Sections in the order shown, with the language key of their title
     * (null: no title). A domain may add a section of its own.
     *
     * @var array<string, string|null>
     */
    public array $sections = [
        'overview'  => null,
        'sales'     => 'Admin.menu.sales',
        'catalog'   => 'Admin.menu.catalog',
        'marketing' => 'Admin.menu.marketing',
        'content'   => 'Admin.menu.content',
        'settings'  => 'Admin.menu.settings',
    ];

    /**
     * @var list<array{section: string, label: string, route: string, icon: string, match: string, permission?: string, order?: int}>
     */
    public array $items = [
        [
            'section' => 'overview',
            'label'   => 'Admin.dashboard.title',
            'route'   => 'admin-dashboard',
            'icon'    => 'layout-dashboard',
            'match'   => 'admin',
        ],
    ];
}
