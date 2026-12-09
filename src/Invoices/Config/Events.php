<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Invoices\Libraries\InvoiceTriggers;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;

// Invoices follow the order: issued when it is paid (prepaid) or shipped
// (cash on delivery), reversed by a credit note when it is refunded.
Events::on('order.statusChanged', static function (Order $order, ?Status $from = null, ?Status $to = null): void {
    (new InvoiceTriggers())->statusChanged($order, $to);
});

Events::on('order.paymentStatusChanged', static function (Order $order, ?PaymentStatus $from = null, ?PaymentStatus $to = null): void {
    (new InvoiceTriggers())->paymentStatusChanged($order, $to);
});
