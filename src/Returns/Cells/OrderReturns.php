<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Cells;

use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Libraries\OrderAccess;
use IgniterShop\Returns\Libraries\WithdrawalWindow;
use IgniterShop\Returns\Models\ComplaintModel;

/**
 * Withdrawal and complaints of an order, shown inside the Orders and
 * Account views, which render them only where the viewer may already see
 * the order: the customer's order page, the account order list and the
 * admin order detail.
 *
 * @internal
 */
final class OrderReturns
{
    /**
     * For the customer's order page: the "withdraw from the contract"
     * button with the deadline, the complaint link, and what was submitted.
     * Until the order is shipped withdrawal is a secondary action and there
     * is no complaint link: there is nothing to complain about yet.
     */
    public function shop(Order $order): string
    {
        $window  = new WithdrawalWindow();
        $shipped = in_array($order->status(), [Status::Shipped, Status::Completed], true);

        return view('IgniterShop\Returns\Views\Shop\_order', [
            'order'            => $order,
            'canWithdraw'      => $window->canWithdraw($order),
            'shipped'          => $shipped,
            'open'             => $window->isOpen($order),
            'deadline'         => $window->deadline($order),
            'hasMadeToMeasure' => $window->hasMadeToMeasure($order),
            'withdrawals'      => $window->withdrawals($order),
            'complaints'       => model(ComplaintModel::class, false)->forOrder($order->id),
            'withdrawalUrl'    => $this->entryUrl('order-withdrawal', 'withdrawal-form', $order),
            'complaintUrl'     => $order->isCancelled() || ! $shipped ? null : $this->entryUrl('order-complaint', 'complaint-form', $order),
            'withdrawalDays'   => config(ReturnsConfig::class)->withdrawalDays,
        ], ['saveData' => false]);
    }

    /**
     * For a row of the account order list: the button while the order
     * may be withdrawn from.
     */
    public function account(Order $order): string
    {
        $window = new WithdrawalWindow();

        if (! $window->canWithdraw($order)) {
            return '';
        }

        $deadline = $window->deadline($order);

        return view('IgniterShop\Returns\Views\Shop\_account', [
            'url'            => $this->entryUrl('order-withdrawal', 'withdrawal-form', $order),
            'deadline'       => $deadline instanceof Time ? $deadline : null,
            'withdrawalDays' => config(ReturnsConfig::class)->withdrawalDays,
        ], ['saveData' => false]);
    }

    /**
     * For the admin order detail: links to the order's withdrawals and
     * complaints.
     */
    public function admin(Order $order): string
    {
        $window = new WithdrawalWindow();

        return view('IgniterShop\Returns\Views\Admin\_order', [
            'withdrawals' => $window->withdrawals($order),
            'complaints'  => model(ComplaintModel::class, false)->forOrder($order->id),
            'deadline'    => $window->deadline($order),
        ], ['saveData' => false]);
    }

    /**
     * The signed-in owner goes straight to the form; anyone else gets the
     * signed entry link.
     */
    private function entryUrl(string $signedRoute, string $formRoute, Order $order): string
    {
        $userId = auth()->id();

        if ($order->belongsToUser($userId !== null ? (int) $userId : null)) {
            return url_to($formRoute, $order->public_id);
        }

        return OrderAccess::signedUrl($signedRoute, $order);
    }
}
