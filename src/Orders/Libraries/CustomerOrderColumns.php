<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use IgniterShop\Customers\Contracts\CustomerListColumnsInterface;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Orders\Services\CustomerOrders;

/**
 * The order count and revenue (cancelled orders excluded) of each
 * customer in the admin customer list.
 */
class CustomerOrderColumns implements CustomerListColumnsInterface
{
    public function headers(): array
    {
        return [
            ['label' => lang('Orders.customer.columns.orders'), 'class' => 'text-end'],
            ['label' => lang('Orders.customer.columns.revenue'), 'class' => 'text-end'],
        ];
    }

    public function values(array $customers): array
    {
        $ids    = array_map(static fn (Customer $customer): int => (int) $customer->id, $customers);
        $stats  = (new CustomerOrders())->stats($ids);
        $values = [];

        foreach ($ids as $id) {
            $row         = $stats[$id] ?? ['count' => 0, 'revenue' => 0];
            $values[$id] = [(string) $row['count'], format_money($row['revenue'])];
        }

        return $values;
    }
}
