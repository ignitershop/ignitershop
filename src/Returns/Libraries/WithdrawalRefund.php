<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Models\OrderItemModel;
use IgniterShop\Returns\Config\Returns as ReturnsConfig;
use IgniterShop\Returns\Entities\Withdrawal;
use IgniterShop\Returns\Enums\WithdrawalStatus;
use IgniterShop\Returns\Models\WithdrawalModel;

/**
 * What a withdrawal refunds, in cents: the withdrawn items as paid and,
 * when the withdrawal covers the whole order, the delivery cost.
 *
 * The consumer gets the delivery cost back only when withdrawing from the
 * whole contract. "Whole" means every piece of
 * every order line is withdrawn by this withdrawal together with the
 * earlier ones that were not rejected; the delivery cost then goes on the
 * withdrawal that completes the order, and only once. An order with a
 * made-to-measure line is never withdrawn whole.
 *
 * The amount is the shipping the order actually paid (`shipping_gross`).
 * The law caps it at the cheapest standard delivery the shop offered; an
 * installation that sells a pricier delivery may refund less by hand.
 *
 * @internal
 */
final readonly class WithdrawalRefund
{
    public function __construct(private ?ReturnsConfig $config = null)
    {
    }

    /**
     * @return array{items: int, shipping: int, total: int}
     */
    public function amounts(Withdrawal $withdrawal, Order $order): array
    {
        $items    = $withdrawal->itemsTotal();
        $shipping = $this->refundsShipping($withdrawal, $order) ? max(0, $order->shipping_gross) : 0;

        return ['items' => $items, 'shipping' => $shipping, 'total' => $items + $shipping];
    }

    /**
     * Whether this withdrawal completes the withdrawal of the whole order.
     */
    public function refundsShipping(Withdrawal $withdrawal, Order $order): bool
    {
        $config = $this->config ?? config(ReturnsConfig::class);

        if (! $config->refundShippingOnFullWithdrawal || $order->shipping_gross < 1) {
            return false;
        }

        $ordered = [];

        foreach (model(OrderItemModel::class, false)->forOrder($order->id) as $item) {
            $ordered[$item->id] = $item->quantity;
        }

        $before = [];

        foreach (model(WithdrawalModel::class, false)->forOrder($order->id) as $earlier) {
            if ($earlier->id >= $withdrawal->id || $earlier->status() === WithdrawalStatus::Rejected) {
                continue;
            }

            self::add($before, $earlier);
        }

        $after = $before;
        self::add($after, $withdrawal);

        return self::covers($after, $ordered) && ! self::covers($before, $ordered);
    }

    /**
     * @param array<int, int> $taken order item id => pieces
     */
    private static function add(array &$taken, Withdrawal $withdrawal): void
    {
        foreach ($withdrawal->items as $line) {
            $id         = (int) $line['order_item_id'];
            $taken[$id] = ($taken[$id] ?? 0) + (int) $line['quantity'];
        }
    }

    /**
     * @param array<int, int> $taken   order item id => pieces withdrawn
     * @param array<int, int> $ordered order item id => pieces ordered
     */
    private static function covers(array $taken, array $ordered): bool
    {
        if ($ordered === []) {
            return false;
        }

        return array_all($ordered, static fn (int $quantity, int $id): bool => ($taken[$id] ?? 0) >= $quantity);
    }
}
