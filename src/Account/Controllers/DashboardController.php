<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use IgniterShop\Account\Config\Account as AccountConfig;

/**
 * GET account: a greeting by first name (none without one), the cells other
 * domains add (slot `account.dashboard`) and the recent orders.
 */
class DashboardController extends AccountBaseController
{
    public function index(): string
    {
        $customer = $this->customer();
        $user     = $this->user();
        $recent   = $this->account->orders($customer, $user, 1, config(AccountConfig::class)->recentOrders);

        return view('IgniterShop\Account\Views\Shop\dashboard', [
            'active'      => 'dashboard',
            'customerId'  => (int) $customer->id,
            'userId'      => (int) $user->id,
            'greetName'   => trim((string) ($customer->first_name ?? '')),
            'orders'      => $recent['orders'],
            'ordersTotal' => $recent['total'],
        ]);
    }
}
