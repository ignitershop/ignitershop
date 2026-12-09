<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Reviews\Services\ReviewService;

// GDPR erasure of a customer (CustomerService::anonymise()): their reviews
// lose the author name, the IP address and the photos.
Events::on('customer.erased', static function (int $customerId): void {
    (new ReviewService())->forgetCustomer($customerId);
});
