<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Config;

use IgniterShop\Pages\Libraries\EmailLinks;
use IgniterShop\Pages\Libraries\PageCoverage;
use IgniterShop\Pages\Libraries\PagesSitemapProvider;
use IgniterShop\Pages\Services\PagesSection;

/**
 * Adds the published pages to sitemap.xml and the pages to catalog:export.
 * The lists are appended to the other domains' entries, not replacing them.
 *
 * @internal
 */
final class Registrar
{
    /**
     * The content pages in catalog:export and catalog:import.
     *
     * @return array{sections: list<class-string>}
     */
    public static function Catalog(): array
    {
        return [
            'sections' => [
                PagesSection::class,
            ],
        ];
    }

    /**
     * The terms, returns and contact pages in the footer of customer e-mails.
     *
     * @return array{linkProviders: list<array{class: class-string, order: int}>}
     */
    public static function Mail(): array
    {
        return [
            'linkProviders' => [
                ['class' => EmailLinks::class, 'order' => 30],
            ],
        ];
    }

    /**
     * @return array{sitemapProviders: list<array{class: class-string, order: int}>}
     */
    public static function Shop(): array
    {
        return [
            'sitemapProviders' => [
                ['class' => PagesSitemapProvider::class, 'order' => 30],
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
                    'section'    => 'content',
                    'label'      => 'Pages.admin.nav',
                    'route'      => 'admin-pages',
                    'icon'       => 'file-text',
                    'permission' => 'pages.manage',
                    'match'      => 'admin/pages*',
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
                ['class' => PageCoverage::class, 'order' => 30],
            ],
        ];
    }

    /**
     * Quick action of the admin search, see IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{actions: list<array<string, int|string>>}
     */
    public static function AdminSearch(): array
    {
        return [
            'actions' => [
                ['label' => 'Pages.admin.new', 'route' => 'admin-page-new', 'icon' => 'plus', 'permission' => 'pages.manage', 'order' => 40],
            ],
        ];
    }
}
