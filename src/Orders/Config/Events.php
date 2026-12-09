<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use IgniterShop\Audit\Services\AuditLogger;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\PaymentTransaction;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Libraries\LowStockAlert;
use IgniterShop\Orders\Libraries\OrderMailer;
use IgniterShop\Orders\Libraries\SellerMailer;
use IgniterShop\Orders\Services\Shipments;

// Order e-mails go through the queue, so a slow or failing mail server
// never holds up checkout or the admin.
Events::on('order.placed', static function (Order $order): void {
    (new OrderMailer())->queue($order, OrderMailer::CONFIRMATION);
});

// The seller hears about every new order, and once when an order takes a
// tracked variant down to the low-stock threshold. Skipped while the
// seller e-mail (Seller.email) is empty.
Events::on('order.placed', static function (Order $order): void {
    if (SellerMailer::recipient() === null) {
        return;
    }

    $mailer = new SellerMailer();
    $mailer->queue($order, SellerMailer::NEW_ORDER);

    $low = (new LowStockAlert())->crossedBy($order);

    if ($low !== []) {
        $mailer->queue($order, SellerMailer::LOW_STOCK, $low);
    }
});

// A manual shipment has no carrier to report its status; it follows the
// order's.
Events::on('order.statusChanged', static function (Order $order): void {
    (new Shipments())->followOrderStatus($order);
});

Events::on('order.statusChanged', static function (Order $order, ?Status $from = null, ?Status $to = null): void {
    if (! $to instanceof Status) {
        return;
    }

    if (! in_array($to->value, config(OrdersConfig::class)->statusMails, true)) {
        return;
    }

    // A status without a template listed in statusMails is a configuration slip: log it, do not break the status change
    if (! in_array($to->value, OrderMailer::MAILS, true)) {
        log_message('error', 'Orders::$statusMails lists "{status}", which has no e-mail template; no e-mail for order {number}.', ['status' => $to->value, 'number' => $order->number]);

        return;
    }

    (new OrderMailer())->queue($order, $to->value);
});

// Audit log: status and payment status, by staff or by the system (user
// null).
Events::on('order.statusChanged', static function (Order $order, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    (new AuditLogger())->log('order.status', 'order', (int) $order->id, AuditLogger::diff(['status' => $from], ['status' => $to]));
});

Events::on('order.paymentStatusChanged', static function (Order $order, ?BackedEnum $from = null, ?BackedEnum $to = null): void {
    (new AuditLogger())->log('order.payment', 'order', (int) $order->id, AuditLogger::diff(['payment_status' => $from], ['payment_status' => $to]));
});

// Refunds through an online gateway: the amount, the transaction and who.
Events::on('order.refunded', static function (Order $order, ?PaymentTransaction $refund = null, ?int $userId = null): void {
    if (! $refund instanceof PaymentTransaction) {
        return;
    }

    (new AuditLogger())->log('order.refund', 'order', (int) $order->id, AuditLogger::diff([], [
        'amount'      => $refund->amount,
        'transaction' => $refund->parent_id,
        'note'        => $refund->note,
    ]), $userId);
});

// A refund the gateway did not report on, settled by staff after checking
// the gateway: what it was settled as, and who.
Events::on('order.refundResolved', static function (Order $order, ?PaymentTransaction $refund = null, ?int $userId = null): void {
    if (! $refund instanceof PaymentTransaction) {
        return;
    }

    (new AuditLogger())->log('order.refundResolved', 'order', (int) $order->id, AuditLogger::diff(['status' => PaymentTransaction::STATUS_PENDING], [
        'status'      => $refund->status,
        'amount'      => $refund->amount,
        'transaction' => $refund->parent_id,
    ]), $userId);
});
