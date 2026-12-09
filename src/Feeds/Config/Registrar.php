<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Config;

/**
 * The domain's entry in the admin sidebar.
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
                    'section'    => 'marketing',
                    'label'      => 'Feeds.admin.nav',
                    'route'      => 'admin-feeds',
                    'icon'       => 'rss',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/feeds*',
                    'order'      => 30,
                ],
            ],
        ];
    }
}
