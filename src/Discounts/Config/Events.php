<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Discounts\Config\Discounts as DiscountsConfig;
use IgniterShop\Discounts\Services\DiscountUsage;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;

// A cancelled order gives its discount uses back (Discounts::$releaseOnCancel).
Events::on('order.statusChanged', static function (Order $order, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    if ($to === Status::Cancelled && config(DiscountsConfig::class)->releaseOnCancel) {
        (new DiscountUsage())->release((int) $order->id);
    }
});
