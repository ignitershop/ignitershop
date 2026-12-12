<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Config;

use IgniterShop\Wishlist\Cells\AccountWishlist;
use IgniterShop\Wishlist\Cells\ProductWishlists;
use IgniterShop\Wishlist\Jobs\WishlistOfferJob;
use IgniterShop\Wishlist\Libraries\WishlistOfferMailer;

/**
 * Wires the domain into the others: the offer e-mail job, the admin menu
 * and the link in the customer account. Keyed arrays are merged into the
 * defaults and lists appended.
 *
 * @internal
 */
final class Registrar
{
    /**
     * @return array{jobHandlers: array<string, class-string>}
     */
    public static function Queue(): array
    {
        return ['jobHandlers' => [WishlistOfferMailer::JOB => WishlistOfferJob::class]];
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
                    'label'      => 'Wishlist.admin.menu',
                    'route'      => 'admin-wishlist',
                    'icon'       => 'heart',
                    'permission' => 'wishlist.manage',
                    'match'      => 'admin/wishlist*',
                    'order'      => 37,
                ],
            ],
        ];
    }

    /**
     * The "Wishlist" entry of the customer account navigation, see
     * IgniterShop\Account\Config\Account::$navigation.
     *
     * @return array{navigation: list<array{key: string, route: string, label: string, icon?: string}>}
     */
    public static function Account(): array
    {
        return [
            'navigation' => [
                ['key' => 'wishlist', 'route' => 'account-wishlist', 'label' => 'Wishlist.page.title', 'icon' => 'heart'],
            ],
        ];
    }

    /**
     * "On N wishlists" under the name in the admin product edit and the
     * saved products on the account dashboard, see
     * IgniterShop\Core\Config\Slots.
     *
     * @return array{cells: list<array{slot: string, cell: string, order: int}>}
     */
    public static function Slots(): array
    {
        return [
            'cells' => [
                ['slot' => 'catalog.admin.product', 'cell' => ProductWishlists::class . '::admin', 'order' => 10],
                ['slot' => 'account.dashboard', 'cell' => AccountWishlist::class . '::dashboard', 'order' => 20],
            ],
        ];
    }
}
