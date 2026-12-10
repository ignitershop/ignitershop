<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;

/**
 * The steps of an order as the customer's e-mails show them: received,
 * paid, being prepared, shipped, each done, the latest one current and the
 * rest still to come. Nothing for a cancelled order. In e-mails the steps
 * also need Orders::$mailProgress; the order page always shows them.
 *
 * @internal
 */
final class OrderProgress
{
    /**
     * @return list<array{key: string, label: string, state: 'current'|'done'|'todo'}>
     */
    public function steps(Order $order, string $locale): array
    {
        return config(OrdersConfig::class)->mailProgress ? $this->forPage($order, $locale) : [];
    }

    /**
     * The same steps for the order page, which does not depend on the
     * e-mail setting.
     *
     * @return list<array{key: string, label: string, state: 'current'|'done'|'todo'}>
     */
    public function forPage(Order $order, string $locale): array
    {
        if ($order->isCancelled()) {
            return [];
        }

        $status  = $order->status();
        $reached = [
            'received' => true,
            // A refunded order was paid: the step stays reached
            'paid'       => $order->isPaid() || $order->paymentStatus() === PaymentStatus::Refunded,
            'processing' => $status !== Status::Pending,
            'shipped'    => $status === Status::Shipped || $status === Status::Completed,
        ];
        $current = (string) array_key_last(array_filter($reached));
        $steps   = [];

        foreach ($reached as $key => $done) {
            $steps[] = [
                'key'   => $key,
                'label' => lang('Orders.mail.progress.' . $key, [], $locale),
                'state' => $key === $current ? 'current' : ($done ? 'done' : 'todo'),
            ];
        }

        return $steps;
    }
}
