<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Config;

use IgniterShop\Customers\Libraries\CustomerSearchProvider;
use IgniterShop\Customers\Libraries\SellerBusinessIdExamples;
use IgniterShop\Customers\Validation\CustomerRules;

/**
 * Adds the domain's validation rules. Only `ruleSets` is returned, as a list,
 * so it is appended to the app's rule sets instead of replacing them.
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
                CustomerRules::class,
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
                    'section'    => 'sales',
                    'label'      => 'Customers.admin.nav',
                    'route'      => 'admin-customers',
                    'icon'       => 'users',
                    'permission' => 'customers.manage',
                    'match'      => 'admin/customers*',
                    'order'      => 25,
                ],
            ],
        ];
    }

    /**
     * Customers in the admin search, see IgniterShop\Admin\Config\AdminSearch.
     *
     * @return array{providers: list<array{class: class-string, order: int}>}
     */
    public static function AdminSearch(): array
    {
        return [
            'providers' => [['class' => CustomerSearchProvider::class, 'order' => 30]],
        ];
    }

    /**
     * The placeholders of the seller's business ids in Settings, from the
     * business id formats, see IgniterShop\Settings\Config\SellerForm.
     *
     * @return array{businessIdExamples: class-string}
     */
    public static function SellerForm(): array
    {
        return ['businessIdExamples' => SellerBusinessIdExamples::class];
    }
}
