<?php

declare(strict_types=1);

namespace IgniterShop\Settings\Config;

use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Settings\Validation\SettingsRules;

/**
 * Adds the domain's validation rules and the seller details catalog:export
 * carries. Only lists and new keys are returned, so they are appended to the
 * defaults instead of replacing them.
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
                SettingsRules::class,
            ],
        ];
    }

    /**
     * The seller details in catalog:export (see
     * IgniterShop\Catalog\Config\Catalog::$settings).
     *
     * @return array{settings: array<string, string>}
     */
    public static function Catalog(): array
    {
        $settings = [];

        foreach (SellerSettings::RULES as $field => $rules) {
            $settings['Seller.' . $field] = $rules;
        }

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
                    'label'      => 'Settings.menu',
                    'route'      => 'admin-settings',
                    'icon'       => 'building-store',
                    'permission' => 'admin.settings',
                    'match'      => 'admin/settings*',
                    'order'      => 30,
                ],
            ],
        ];
    }
}
