<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Config;

/**
 * The admin's look in catalog:export (see
 * IgniterShop\Catalog\Config\Catalog::$settings), when it is stored in the
 * settings table rather than .env.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{settings: array<string, string>}
     */
    public static function Catalog(): array
    {
        return [
            'settings' => [
                'Admin.logo'         => 'permit_empty|max_length[255]|regex_match[/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g|avif)\z/i]',
                'Admin.logoDark'     => 'permit_empty|max_length[255]|regex_match[/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g|avif)\z/i]',
                'Admin.primaryColor' => 'permit_empty|regex_match[/\A#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\z/]',
            ],
        ];
    }
}
