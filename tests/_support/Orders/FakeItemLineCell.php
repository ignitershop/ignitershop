<?php

declare(strict_types=1);

namespace Tests\Support\Orders;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Entities\OrderItem;

/**
 * A cell of the `orders.mail.item` slot, as an add-on would register one.
 */
final class FakeItemLineCell
{
    public function line(Order $order, OrderItem $item): string
    {
        return $item->sku === 'ENGRAVED' ? '<br><span data-fake-line>Engraving: Jane for ' . $order->number . '</span>' : '';
    }
}
