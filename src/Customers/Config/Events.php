<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Customers\Services\CustomerService;

// A guest who bought before registering gets their customer record linked
// once they log in with the same, verified e-mail.
Events::on('login', static function (User $user): void {
    (new CustomerService())->linkUser($user);
});
