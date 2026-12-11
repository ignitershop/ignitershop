<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;

/**
 * The orders of a customer record, for the panels other domains add to the
 * admin customer screens: placed under the customer, or by the account
 * linked to it.
 *
 * @internal
 */
final class CustomerOrders
{
    /**
     * Newest first.
     *
     * @param int|null $userId the linked account, null for none
     *
     * @return list<Order>
     */
    public function all(int $customerId, ?int $userId): array
    {
        $orders = model(OrderModel::class, false);

        if ($userId === null) {
            $orders->where('customer_id', $customerId);
        } else {
            $orders->groupStart()
                ->where('user_id', $userId)
                ->orWhere('customer_id', $customerId)
                ->groupEnd();
        }

        /** @var list<Order> $rows */
        $rows = $orders->orderBy('placed_at', 'DESC')->orderBy('id', 'DESC')->findAll();

        return $rows;
    }

    /**
     * The newest order, or null when there is none.
     *
     * @param int|null $userId the linked account, null for none
     */
    public function latest(int $customerId, ?int $userId): ?Order
    {
        $orders = model(OrderModel::class, false);

        if ($userId === null) {
            $orders->where('customer_id', $customerId);
        } else {
            $orders->groupStart()
                ->where('user_id', $userId)
                ->orWhere('customer_id', $customerId)
                ->groupEnd();
        }

        $row = $orders->orderBy('placed_at', 'DESC')->orderBy('id', 'DESC')->first();

        return $row instanceof Order ? $row : null;
    }

    /**
     * Ids and numbers of the customer's orders, newest first.
     *
     * @return array<int, string> order id => number
     */
    public function numbers(int $customerId, ?int $userId): array
    {
        $numbers = [];

        foreach ($this->all($customerId, $userId) as $order) {
            $numbers[$order->id] = $order->number;
        }

        return $numbers;
    }

    /**
     * Order count and revenue (cancelled orders excluded) per customer.
     *
     * @param list<int> $customerIds
     *
     * @return array<int, array{count: int, revenue: int}>
     */
    public function stats(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $db   = db_connect();
        $rows = $db->table('orders')
            ->select('customer_id, COUNT(*) AS order_count')
            ->select('SUM(CASE WHEN status <> ' . $db->escape(Status::Cancelled->value) . ' THEN total_gross ELSE 0 END) AS revenue', false)
            ->whereIn('customer_id', $customerIds)
            ->groupBy('customer_id')
            ->get()
            ->getResultArray();

        $stats = [];

        foreach ($rows as $row) {
            $stats[(int) $row['customer_id']] = ['count' => (int) $row['order_count'], 'revenue' => (int) $row['revenue']];
        }

        return $stats;
    }

    /**
     * Orders of the customer not completed yet (pending, processing or
     * shipped).
     */
    public function openCount(int $customerId): int
    {
        return model(OrderModel::class, false)
            ->where('customer_id', $customerId)
            ->whereIn('status', [Status::Pending->value, Status::Processing->value, Status::Shipped->value])
            ->countAllResults();
    }
}
