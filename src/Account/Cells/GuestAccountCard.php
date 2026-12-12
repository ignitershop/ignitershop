<?php

declare(strict_types=1);

namespace IgniterShop\Account\Cells;

use IgniterShop\Account\Services\GuestAccountService;
use IgniterShop\Orders\Entities\Order;

/**
 * The "Create an account" offer on the order page of a guest (slot
 * `orders.shop.show`): shown only to a visitor who is not signed in, and
 * only while the order is not in an account. An address that already has
 * an account gets "sign in and the order appears in your account" instead.
 *
 * @internal
 */
final class GuestAccountCard
{
    public function shop(Order $order): string
    {
        if (auth()->loggedIn()) {
            return '';
        }

        $service = new GuestAccountService();
        $state   = $service->stateFor($order);

        if ($state === GuestAccountService::NONE) {
            return '';
        }

        return view('IgniterShop\Account\Views\Shop\_guest_account', [
            'state'      => $state,
            'requestUrl' => $state === GuestAccountService::OFFER ? $service->requestUrl($order) : null,
        ], ['saveData' => false]);
    }
}
