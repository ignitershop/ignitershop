<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;

/**
 * What the withdrawal and complaint pages of an order need to sit in the
 * right layout: the signed-in owner gets the account (navigation item
 * "orders"), anyone else the shop layout; `orderUrl` is the way back to the
 * order page (the account order for the owner, a signed link otherwise).
 *
 * @internal
 */
final class OrderPageFrame
{
    /**
     * @return array{active: string, owner: bool, orderUrl: string}
     */
    public static function for(Order $order): array
    {
        $userId = auth()->id();
        $owner  = $order->belongsToUser($userId !== null ? (int) $userId : null);

        return [
            'active'   => 'orders',
            'owner'    => $owner,
            'orderUrl' => $owner ? url_to('account-order', $order->public_id) : (new OrderLinks())->signedUrl($order),
        ];
    }
}
