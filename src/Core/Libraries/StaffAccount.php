<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

use CodeIgniter\Shield\Entities\User;

/**
 * Whether a user is a staff account. Staff and customer accounts are kept
 * apart: a staff account is never given a customer's cart, wishlist, orders
 * or checkout. Staff are those who may open the admin.
 *
 * @internal
 */
final class StaffAccount
{
    public static function is(?User $user): bool
    {
        return $user instanceof User && $user->can('admin.access');
    }
}
