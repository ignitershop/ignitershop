<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\I18n\Time;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Cart\Exceptions\DiscountUnavailableException;
use IgniterShop\Orders\Enums\Status;

/**
 * How often discounts were used, by whom, and recording their use.
 *
 * A customer is the order e-mail (case-insensitive) or the signed-in user,
 * so a guest and an account with the same e-mail count as one. Uses of a
 * cancelled order are released (released_at) and no longer count; neither
 * do cancelled orders for "first order only".
 *
 * redeem() runs inside the order placement transaction and locks the
 * discount rows (SELECT … FOR UPDATE), so two orders can never both take
 * the last use of a limited discount.
 *
 * @internal
 */
final readonly class DiscountUsage
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Unreleased uses of the discount by the customer.
     */
    public function customerUses(int $discountId, ?string $email, ?int $userId, ?int $exceptOrderId = null): int
    {
        if (! self::knowsCustomer($email, $userId)) {
            return 0;
        }

        $builder = $this->db->table('discount_usages u')
            ->join('orders o', 'o.id = u.order_id')
            ->where('u.discount_id', $discountId)
            ->where('u.released_at');

        if ($exceptOrderId !== null) {
            $builder->where('u.order_id !=', $exceptOrderId);
        }

        return $this->forCustomer($builder, $email, $userId)->countAllResults();
    }

    /**
     * Whether the customer has an order that was not cancelled.
     */
    public function hasOrders(?string $email, ?int $userId, ?int $exceptOrderId = null): bool
    {
        if (! self::knowsCustomer($email, $userId)) {
            return false;
        }

        $builder = $this->db->table('orders o')->where('o.status !=', Status::Cancelled->value);

        if ($exceptOrderId !== null) {
            $builder->where('o.id !=', $exceptOrderId);
        }

        return $this->forCustomer($builder, $email, $userId)->countAllResults() > 0;
    }

    /**
     * Records one use of every applied discount for the order, after
     * checking its limits again under a row lock.
     *
     * @throws DiscountUnavailableException
     */
    public function redeem(DiscountResult $result, int $orderId, DiscountContext $context): void
    {
        $applied = [];

        foreach ($result->discounts as $discount) {
            if ($discount->id !== null) {
                $applied[$discount->id] = $discount;
            }
        }

        if ($applied === []) {
            return;
        }

        ksort($applied);
        $rows = $this->lock(array_keys($applied));
        $now  = Time::now()->toDateTimeString();

        foreach ($applied as $id => $discount) {
            $row = $rows[$id] ?? null;

            if ($row === null || (int) $row['is_active'] !== 1) {
                throw new DiscountUnavailableException(lang('Discounts.errors.invalid'));
            }

            if ($row['usage_limit'] !== null && (int) $row['used_count'] >= (int) $row['usage_limit']) {
                throw new DiscountUnavailableException(lang('Discounts.errors.usedUp'));
            }

            if ($row['usage_limit_per_customer'] !== null && $this->customerUses($id, $context->email, $context->userId, $orderId) >= (int) $row['usage_limit_per_customer']) {
                throw new DiscountUnavailableException(lang('Discounts.errors.alreadyUsed'));
            }

            if ((int) $row['first_order_only'] === 1 && $this->hasOrders($context->email, $context->userId, $orderId)) {
                throw new DiscountUnavailableException(lang('Discounts.errors.firstOrderOnly'));
            }

            $this->db->table('discount_usages')->insert([
                'discount_id'    => $id,
                'order_id'       => $orderId,
                'code'           => $discount->code,
                'amount_gross'   => $discount->goodsGross(),
                'shipping_gross' => $discount->shippingGross,
                'created_at'     => $now,
            ]);
            $this->db->table('discounts')->set('used_count', 'used_count + 1', false)->where('id', $id)->update();
        }
    }

    /**
     * Gives the uses of a cancelled order back. Safe to call twice.
     */
    public function release(int $orderId): void
    {
        $this->db->transStart();

        $usages = $this->db->table('discount_usages')
            ->select('id, discount_id')
            ->where('order_id', $orderId)
            ->where('released_at')
            ->get()
            ->getResultArray();

        if ($usages !== []) {
            $this->lock(array_map(static fn (array $row): int => (int) $row['discount_id'], $usages));

            foreach ($usages as $usage) {
                $this->db->table('discount_usages')->where('id', $usage['id'])->where('released_at')->update(['released_at' => Time::now()->toDateTimeString()]);

                if ($this->db->affectedRows() === 1) {
                    $this->db->table('discounts')->set('used_count', 'used_count - 1', false)->where('id', $usage['discount_id'])->where('used_count >', 0)->update();
                }
            }
        }

        $this->db->transComplete();
    }

    /**
     * Uses, orders and money of a discount, for the admin.
     *
     * @return array{uses: int, released: int, goods_gross: int, shipping_gross: int}
     */
    public function stats(int $discountId): array
    {
        $row = $this->db->table('discount_usages')
            ->select('SUM(CASE WHEN released_at IS NULL THEN 1 ELSE 0 END) AS uses', false)
            ->select('SUM(CASE WHEN released_at IS NULL THEN 0 ELSE 1 END) AS released', false)
            ->select('SUM(CASE WHEN released_at IS NULL THEN amount_gross ELSE 0 END) AS goods_gross', false)
            ->select('SUM(CASE WHEN released_at IS NULL THEN shipping_gross ELSE 0 END) AS shipping_gross', false)
            ->where('discount_id', $discountId)
            ->get()
            ->getRowArray() ?? [];

        return [
            'uses'           => (int) ($row['uses'] ?? 0),
            'released'       => (int) ($row['released'] ?? 0),
            'goods_gross'    => (int) ($row['goods_gross'] ?? 0),
            'shipping_gross' => (int) ($row['shipping_gross'] ?? 0),
        ];
    }

    /**
     * The latest uses with their orders, for the admin.
     *
     * @return list<array{order_id: int, number: string, placed_at: string, amount_gross: int, shipping_gross: int, released: bool}>
     */
    public function recent(int $discountId, int $limit = 20): array
    {
        $rows = $this->db->table('discount_usages u')
            ->select('u.order_id, o.number, o.placed_at, u.amount_gross, u.shipping_gross, u.released_at')
            ->join('orders o', 'o.id = u.order_id')
            ->where('u.discount_id', $discountId)
            ->orderBy('u.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'order_id'       => (int) $row['order_id'],
            'number'         => (string) $row['number'],
            'placed_at'      => (string) $row['placed_at'],
            'amount_gross'   => (int) $row['amount_gross'],
            'shipping_gross' => (int) $row['shipping_gross'],
            'released'       => $row['released_at'] !== null,
        ], $rows);
    }

    private static function knowsCustomer(?string $email, ?int $userId): bool
    {
        return ($email !== null && trim($email) !== '') || $userId !== null;
    }

    /**
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function forCustomer(BaseBuilder $builder, ?string $email, ?int $userId): BaseBuilder
    {
        $builder->groupStart();

        // The column's collation compares case-insensitively.
        if ($email !== null && trim($email) !== '') {
            $builder->where('o.email', trim($email));
        }

        if ($userId !== null) {
            $builder->orWhere('o.user_id', $userId);
        }

        return $builder->groupEnd();
    }

    /**
     * Locks the discount rows until the transaction ends, in id order.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>> id => row
     */
    private function lock(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        $result = $this->db->query(
            'SELECT id, is_active, usage_limit, used_count, usage_limit_per_customer, first_order_only FROM '
            . $this->db->escapeIdentifiers($this->db->prefixTable('discounts'))
            . ' WHERE id IN ? ORDER BY id FOR UPDATE',
            [$ids],
        );
        $rows = [];

        foreach ($result instanceof BaseResult ? $result->getResultArray() : [] as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }
}
