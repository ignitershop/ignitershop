<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Config;

use IgniterShop\Consent\Cells\Consent;
use IgniterShop\Consent\Libraries\ToolsContentSecurityPolicy;

/**
 * The domain's admin menu entry, the origins of its measuring tools in the
 * Content-Security-Policy and its parts of the shop layout. Only lists are
 * returned, so they are appended to the defaults.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The measuring tools' origins (IgniterShop\Core\Config\ContentSecurity),
     * after the platform's own carriers.
     *
     * @return array{sourceProviders: list<array{class: class-string, order: int}>}
     */
    public static function ContentSecurity(): array
    {
        return [
            'sourceProviders' => [
                ['class' => ToolsContentSecurityPolicy::class, 'order' => 20],
            ],
        ];
    }

    /**
     * Umami in the head, the visitor's choice and the banner at the end of
     * the body (IgniterShop\Core\Config\ShopLayout).
     *
     * @return array{headCells: list<array{cell: string, order: int}>, bodyCells: list<array{cell: string, order: int}>}
     */
    public static function ShopLayout(): array
    {
        return [
            'headCells' => [
                ['cell' => Consent::class . '::head', 'order' => 10],
            ],
            'bodyCells' => [
                ['cell' => Consent::class . '::body', 'order' => 10],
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
                    'section'    => 'marketing',
                    'label'      => 'Consent.admin.menu',
                    'route'      => 'admin-consent',
                    'icon'       => 'cookie',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/consent*',
                    'order'      => 50,
                ],
            ],
        ];
    }
}
