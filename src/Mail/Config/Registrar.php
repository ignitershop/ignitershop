<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Config;

use IgniterShop\Mail\Cells\AccountHelpLine;
use IgniterShop\Mail\Validation\MailRules;

/**
 * The domain's validation rules and its admin menu entry. Only lists are
 * returned, so they are appended to the app's values.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{ruleSets: list<class-string>}
     */
    public static function Validation(): array
    {
        return [
            'ruleSets' => [
                MailRules::class,
            ],
        ];
    }

    /**
     * The help line at the end of the account dashboard, see
     * IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'account.dashboard', 'cell' => AccountHelpLine::class . '::dashboard', 'order' => 90],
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
                    'label'      => 'Mail.menu',
                    'route'      => 'admin-mail',
                    'icon'       => 'mail-cog',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/mail*',
                    'order'      => 31,
                ],
            ],
        ];
    }
}
