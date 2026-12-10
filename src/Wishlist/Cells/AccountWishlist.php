<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Cells;

use IgniterShop\Wishlist\Services\WishlistService;

/**
 * "N saved products" with a link to the list on the account dashboard
 * (slot `account.dashboard`, registered in Config\Registrar). Nothing for an
 * empty list or while the wishlist is off.
 *
 * @internal
 */
final class AccountWishlist
{
    /**
     * @param array{customerId: int, userId: int} $params the list is the signed-in visitor's own
     */
    public function dashboard(array $params): string
    {
        $service = new WishlistService();

        if (! $service->isAvailable()) {
            return '';
        }

        $count = $service->count();

        if ($count === 0) {
            return '';
        }

        return view('IgniterShop\Wishlist\Views\Shop\_dashboard_card', ['count' => $count], ['saveData' => false]);
    }
}
