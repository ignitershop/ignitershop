<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Wishlist\Services\WishlistService;

// The list a visitor kept as a guest is merged into their account's list
// once they log in; the guest cookie is then forgotten.
Events::on('login', static function (User $user): void {
    (new WishlistService())->handleLogin($user);
});
