<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Cells;

use IgniterShop\Orders\Libraries\OrderProgress;
use IgniterShop\Orders\Services\CustomerOrders;

/**
 * The customer's latest order with its progress on the account dashboard
 * (slot `account.dashboard`, registered in Config\Registrar), and a "Pay"
 * link while it awaits payment. Nothing for a customer without orders.
 *
 * @internal
 */
final class AccountOrder
{
    public function dashboard(int $customerId, ?int $userId): string
    {
        $order = (new CustomerOrders())->latest($customerId, $userId);

        if ($order === null) {
            return '';
        }

        return view('IgniterShop\Orders\Views\Shop\_dashboard_latest', [
            'order' => $order,
            'steps' => (new OrderProgress())->forPage($order, service('request')->getLocale()),
        ], ['saveData' => false]);
    }
}
