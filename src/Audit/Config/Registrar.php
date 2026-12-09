<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Config;

/**
 * Adds the domain to the admin sidebar.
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
                    'label'      => 'Audit.nav',
                    'route'      => 'admin-audit',
                    'icon'       => 'history',
                    'permission' => 'audit.view',
                    'match'      => 'admin/audit*',
                    'order'      => 50,
                ],
            ],
        ];
    }
}
