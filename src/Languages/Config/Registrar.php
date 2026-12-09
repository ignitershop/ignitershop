<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Config;

use IgniterShop\Languages\Libraries\MissingTranslationsNotice;

/**
 * The sidebar entry, the dashboard notice about missing translations and
 * the enabled languages in catalog:export.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The enabled languages in catalog:export (see
     * IgniterShop\Catalog\Config\Catalog::$settings): a list of locale codes.
     *
     * @return array{settings: array<string, string>}
     */
    public static function Catalog(): array
    {
        return [
            'settings' => [
                'Languages.enabled[]' => 'alpha_dash|max_length[10]',
            ],
        ];
    }

    /**
     * @return array{items: list<array<string, int|string>>}
     */
    public static function AdminMenu(): array
    {
        return [
            'items' => [
                [
                    'section'    => 'settings',
                    'label'      => 'Languages.menu',
                    'route'      => 'admin-languages',
                    'icon'       => 'language',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/settings/languages*',
                    'order'      => 35,
                ],
            ],
        ];
    }

    /**
     * @return array{noticeProviders: list<array{class: class-string, order: int}>}
     */
    public static function Dashboard(): array
    {
        return [
            'noticeProviders' => [['class' => MissingTranslationsNotice::class, 'order' => 20]],
        ];
    }
}
