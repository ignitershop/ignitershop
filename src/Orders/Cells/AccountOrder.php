<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Cells;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderProgress;
use IgniterShop\Orders\Services\CustomerOrders;
use IgniterShop\Orders\Services\OnlinePayments;
use IgniterShop\Payments\Services\PaymentService;

/**
 * The customer's latest order with its progress on the account dashboard
 * (slot `account.dashboard`, registered in Config\Registrar), and a "Pay"
 * link while there is something to pay (an online payment that can be
 * started or retried, or a prepaid method such as a bank transfer). Nothing
 * for a customer without orders.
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
            'toPay' => $this->toPay($order),
        ], ['saveData' => false]);
    }

    private function toPay(Order $order): bool
    {
        if ((new OnlinePayments())->canPay($order)) {
            return true;
        }

        return $order->awaitsPayment() && (new PaymentService())->requiresPrepayment($order->payment_method_code);
    }
}
