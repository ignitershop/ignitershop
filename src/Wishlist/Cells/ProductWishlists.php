<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Cells;

use IgniterShop\Wishlist\Services\WishlistInsights;

/**
 * "On N wishlists" under the product name in the admin product edit (slot
 * `catalog.admin.product`, registered in Config\Registrar). Links to the
 * wishlist insights for staff who may open them.
 *
 * @internal
 */
final class ProductWishlists
{
    /**
     * @param array{productId: int|string} $params
     */
    public function admin(array $params): string
    {
        $count = (new WishlistInsights())->countForProduct((int) $params['productId']);

        if ($count === 0) {
            return '';
        }

        $text = esc(lang('Wishlist.admin.onLists', [$count]));
        $link = auth()->user()?->can('wishlist.manage') === true
            ? ' <a href="' . esc(url_to('admin-wishlist') . '?period=0', 'attr') . '">' . esc(lang('Wishlist.admin.showInsights')) . '</a>'
            : '';

        return '<div class="text-secondary mt-1" data-wishlist-count>' . icon('heart') . ' ' . $text . $link . '</div>';
    }
}
