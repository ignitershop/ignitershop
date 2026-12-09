<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Cart\Services\CartService;

// The cart a visitor filled as a guest is merged into their own cart once
// they log in; the cookie then points at the merged cart.
Events::on('login', static function (User $user): void {
    (new CartService())->handleLogin($user);
});

// GDPR erasure of a customer (CustomerService::anonymise()): their carts
// forget the e-mail, the marketing consent and the addresses.
Events::on('customer.erased', static function (int $customerId, string $email = ''): void {
    (new CartService())->forgetCustomer($customerId, $email);
});
