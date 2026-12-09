<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use IgniterShop\Catalog\Libraries\CategoryCoverage;
use IgniterShop\Catalog\Libraries\OptionCoverage;
use IgniterShop\Catalog\Libraries\OptionValueCoverage;
use IgniterShop\Catalog\Libraries\ProductCoverage;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Libraries\ProductIndexer;
use IgniterShop\Catalog\Libraries\ProductSearchProvider;
use IgniterShop\Catalog\Validation\CatalogRules;

/**
 * Adds the domain's validation rules and its search indexer. Only lists
 * are returned, so they are appended to the defaults instead of
 * replacing them.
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
                CatalogRules::class,
            ],
        ];
    }

    /**
     * @return array{indexers: list<class-string>}
     */
    public static function Search(): array
    {
        return [
            'indexers' => [
                ProductIndexer::class,
            ],
        ];
    }

    /**
     * Product documents are stored by the Media domain; this domain
     * decides who sees them (ProductDocuments).
     *
     * @return array{sources: array<string, class-string>}
     */
    public static function Media(): array
    {
        return [
            'sources' => [
                ProductDocuments::SOURCE => ProductDocuments::class,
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
                    'section'    => 'catalog',
                    'label'      => 'Catalog.admin.products.title',
                    'route'      => 'admin-catalog-products',
                    'icon'       => 'package',
                    'permission' => 'catalog.manage',
                    'match'      => 'admin/catalog/products*',
                    'order'      => 10,
                ],
                [
                    'section'    => 'catalog',
                    'label'      => 'Catalog.stock.title',
                    'route'      => 'admin-catalog-stock',
                    'icon'       => 'stack-2',
                    'permission' => 'catalog.manage',
                    'match'      => 'admin/catalog/stock*',
                    'order'      => 15,
                ],
                [
                    'section'    => 'catalog',
                    'label'      => 'Catalog.admin.categories.title',
                    'route'      => 'admin-catalog-categories',
                    'icon'       => 'category',
                    'permission' => 'catalog.manage',
                    'match'      => 'admin/catalog/categories*',
                    'order'      => 20,
                ],
                [
                    'section'    => 'catalog',
                    'label'      => 'Catalog.admin.options.title',
                    'route'      => 'admin-catalog-options',
                    'icon'       => 'adjustments-horizontal',
                    'permission' => 'catalog.manage',
                    'match'      => 'admin/catalog/options*',
                    'order'      => 30,
                ],
            ],
        ];
    }

    /**
     * Products in the admin search and its quick actions, see
     * IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>, actions: list<array<string, int|string>>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => ProductSearchProvider::class, 'order' => 10]],
            'actions'   => [
                ['label' => 'Catalog.admin.products.new', 'route' => 'admin-catalog-product-new', 'icon' => 'plus', 'permission' => 'catalog.manage', 'order' => 10],
                ['label' => 'Catalog.admin.categories.new', 'route' => 'admin-catalog-category-new', 'icon' => 'plus', 'permission' => 'catalog.manage', 'order' => 20],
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
                ['class' => ProductCoverage::class, 'order' => 10],
                ['class' => CategoryCoverage::class, 'order' => 11],
                ['class' => OptionCoverage::class, 'order' => 12],
                ['class' => OptionValueCoverage::class, 'order' => 13],
            ],
        ];
    }
}
