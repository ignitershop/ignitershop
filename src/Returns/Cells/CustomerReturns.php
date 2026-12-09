<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Cells;

use IgniterShop\Orders\Services\CustomerOrders;
use IgniterShop\Returns\Entities\Complaint;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Models\ComplaintModel;
use IgniterShop\Returns\Models\WithdrawalModel;

/**
 * The withdrawals and complaints card of the admin customer detail (slot
 * `customers.admin.show`, a page that customers.manage guards). The rows
 * link to the withdrawal or complaint for staff who may manage orders.
 *
 * @internal
 */
final class CustomerReturns
{
    public function admin(int $customerId, ?int $userId): string
    {
        $orderNumbers = (new CustomerOrders())->numbers($customerId, $userId);
        $orderIds     = array_keys($orderNumbers);

        return view('IgniterShop\Returns\Views\Admin\_customer', [
            'withdrawals'  => $this->ofOrders(WithdrawalModel::class, $orderIds),
            'complaints'   => $this->ofOrders(ComplaintModel::class, $orderIds),
            'orderNumbers' => $orderNumbers,
            'canSeeOrders' => auth()->user()?->can('orders.manage') === true,
        ], ['saveData' => false]);
    }

    /**
     * Withdrawals or complaints of the given orders, newest first.
     *
     * @param class-string<ComplaintModel|WithdrawalModel> $modelClass
     * @param list<int>                                    $orderIds
     *
     * @return list<Complaint|Withdrawal>
     */
    private function ofOrders(string $modelClass, array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        /** @var list<Complaint|Withdrawal> $rows */
        $rows = model($modelClass, false)
            ->whereIn('order_id', $orderIds)
            ->orderBy('submitted_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        return $rows;
    }
}
