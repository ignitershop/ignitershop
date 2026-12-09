<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Inquiries\Services\InquiryService;
use IgniterShop\Orders\Entities\Order;

// An ordered quote points at its order (the order line itself already
// holds inquiry_id, unique, so a quote is never ordered twice).
Events::on('order.placed', static function (Order $order): void {
    (new InquiryService())->markOrdered($order);
});
