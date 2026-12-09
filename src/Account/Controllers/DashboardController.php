<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use IgniterShop\Account\Config\Account as AccountConfig;

/**
 * GET account: greeting, recent orders and links to the other pages.
 */
class DashboardController extends AccountBaseController
{
    public function index(): string
    {
        $customer = $this->customer();
        $user     = $this->user();
        $recent   = $this->account->orders($customer, $user, 1, config(AccountConfig::class)->recentOrders);
        $name     = $customer->first_name ?? '';

        return view('IgniterShop\Account\Views\Shop\dashboard', [
            'active'      => 'dashboard',
            'greetName'   => $name !== '' ? $name : (string) $user->getEmail(),
            'orders'      => $recent['orders'],
            'ordersTotal' => $recent['total'],
        ]);
    }
}
