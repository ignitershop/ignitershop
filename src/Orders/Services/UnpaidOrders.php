<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\I18n\Time;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Enums\PaymentStatus;
use IgniterShop\Orders\Enums\Status;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Payments\Services\PaymentService;

/**
 * Cancels orders that were placed with a method requiring prepayment and
 * stayed pending and unpaid for `Orders::$unpaidOrderLifetime` days, so
 * the stock they took is not held for good. Orders paid later by design
 * (cash on delivery) are never touched. Each one goes through
 * OrderStatus::cancelUnpaid(): stock return, history row (no user, with a
 * note) and `order.statusChanged`, which sends the usual cancellation
 * e-mail.
 *
 * @internal
 */
final readonly class UnpaidOrders
{
    private OrdersConfig $config;
    private OrderModel $orders;
    private PaymentService $payments;
    private OrderStatus $status;

    public function __construct(?OrdersConfig $config = null, ?PaymentService $payments = null)
    {
        $this->config   = $config ?? OrdersConfig::current();
        $this->orders   = model(OrderModel::class, false);
        $this->payments = $payments ?? new PaymentService();
        $this->status   = new OrderStatus();
    }

    /**
     * Whether the release is turned on (a lifetime of at least one day).
     */
    public function isEnabled(): bool
    {
        return $this->config->unpaidOrderLifetime !== null && $this->config->unpaidOrderLifetime > 0;
    }

    /**
     * @return array{cancelled: int, kept: int}
     */
    public function release(?Time $now = null): array
    {
        $result = ['cancelled' => 0, 'kept' => 0];

        if (! $this->isEnabled()) {
            return $result;
        }

        $days   = (int) $this->config->unpaidOrderLifetime;
        $cutoff = ($now ?? Time::now())->subDays($days)->toDateTimeString();

        /** @var list<Order> $candidates */
        $candidates = $this->orders
            ->where('status', Status::Pending->value)
            ->whereIn('payment_status', [PaymentStatus::Pending->value, PaymentStatus::Failed->value])
            ->where('placed_at <', $cutoff)
            ->orderBy('id')
            ->findAll();

        $prepaid = [];

        foreach ($candidates as $order) {
            $code = $order->payment_method_code;
            $prepaid[$code] ??= $this->payments->requiresPrepayment($code);

            if (! $prepaid[$code]) {
                $result['kept']++;

                continue;
            }

            $note = lang('Orders.unpaid.historyNote', [$days], $order->locale);

            if ($this->status->cancelUnpaid($order, $note) instanceof Order) {
                $result['cancelled']++;
            } else {
                $result['kept']++;
            }
        }

        return $result;
    }
}
