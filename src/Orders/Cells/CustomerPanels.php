<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Cells;

use IgniterShop\Orders\Services\CustomerOrders;

/**
 * What Orders shows on the admin customer detail (slots
 * `customers.admin.show` and `customers.admin.consents`, a page that
 * customers.manage guards): the customer's orders, and the terms they
 * accepted with each.
 *
 * @internal
 */
final class CustomerPanels
{
    /**
     * The orders card with the count and the revenue. The numbers link to
     * the order detail for staff who may open it.
     */
    public function orders(int $customerId, ?int $userId): string
    {
        $orders  = (new CustomerOrders())->all($customerId, $userId);
        $revenue = 0;

        foreach ($orders as $order) {
            if (! $order->isCancelled()) {
                $revenue += $order->total_gross;
            }
        }

        return view('IgniterShop\Orders\Views\Admin\customer\_orders', [
            'orders'       => $orders,
            'revenue'      => $revenue,
            'canSeeOrders' => auth()->user()?->can('orders.manage') === true,
        ], ['saveData' => false]);
    }

    /**
     * The terms version accepted with each order, inside the consents card;
     * nothing when the customer has no orders.
     */
    public function terms(int $customerId, ?int $userId): string
    {
        $orders = (new CustomerOrders())->all($customerId, $userId);

        if ($orders === []) {
            return '';
        }

        return view('IgniterShop\Orders\Views\Admin\customer\_terms', ['orders' => $orders], ['saveData' => false]);
    }
}
