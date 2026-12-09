<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Discounts\Data\DiscountRule;
use IgniterShop\Discounts\Enums\DiscountScope;
use IgniterShop\Discounts\Enums\DiscountType;

/**
 * Loads discount rules for the cart: the automatic ones in force and a
 * rule by its coupon code, named in the current locale (falling back to
 * the default one) and with their targets resolved.
 *
 * @internal
 */
final class DiscountRules
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @var array<int, list<int>>|null category id => ids of its children, for one request
     */
    private ?array $childrenOf = null;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Active automatic rules (no code) in force at the given time and not
     * used up, oldest first.
     *
     * @return list<DiscountRule>
     */
    public function automatic(?DateTimeInterface $now = null): array
    {
        $now = Time::createFromInstance($now ?? Time::now())->toDateTimeString();

        $rows = $this->select()
            ->where('d.is_active', 1)
            ->where('d.code')
            ->groupStart()->where('d.starts_at')->orWhere('d.starts_at <=', $now)->groupEnd()
            ->groupStart()->where('d.ends_at')->orWhere('d.ends_at >', $now)->groupEnd()
            ->groupStart()->where('d.usage_limit')->orWhere('d.used_count < d.usage_limit', null, false)->groupEnd()
            ->orderBy('d.id', 'ASC')
            ->get()
            ->getResultArray();

        return $this->rules($rows);
    }

    /**
     * The rule with this coupon code (case-insensitive), whatever its
     * state, so the customer can be told why it does not apply.
     */
    public function byCode(string $code): ?DiscountRule
    {
        $rows = $this->select()->where('d.code', strtoupper(trim($code)))->get()->getResultArray();

        return $this->rules($rows)[0] ?? null;
    }

    /**
     * Category ids of the given products.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<int>> product id => category ids
     */
    public function productCategories(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $map = [];

        foreach ($this->db->table('product_categories')->select('product_id, category_id')->whereIn('product_id', array_values(array_unique($productIds)))->get()->getResultArray() as $row) {
            $map[(int) $row['product_id']][] = (int) $row['category_id'];
        }

        return $map;
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function select(): BaseBuilder
    {
        $locale  = service('language')->getLocale();
        $default = config('App')->defaultLocale;

        return $this->db->table('discounts d')
            ->select('d.*, COALESCE(t.name, td.name) AS name')
            ->join('discount_translations t', 't.discount_id = d.id AND t.locale = ' . $this->db->escape($locale), 'left')
            ->join('discount_translations td', 'td.discount_id = d.id AND td.locale = ' . $this->db->escape($default), 'left');
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<DiscountRule>
     */
    private function rules(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids        = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $products   = $this->targets('discount_products', 'product_id', $ids);
        $categories = $this->targets('discount_categories', 'category_id', $ids);
        $rules      = [];

        foreach ($rows as $row) {
            $id   = (int) $row['id'];
            $type = DiscountType::tryFrom((string) $row['type']);

            if ($type === null) {
                continue;
            }

            $rules[] = new DiscountRule(
                id: $id,
                name: is_string($row['name']) && $row['name'] !== '' ? $row['name'] : lang('Discounts.defaultName'),
                code: $row['code'] !== null ? (string) $row['code'] : null,
                type: $type,
                value: (int) $row['value'],
                scope: DiscountScope::tryFrom((string) $row['scope']) ?? DiscountScope::Order,
                productIds: $products[$id] ?? [],
                categoryIds: $this->withDescendants($categories[$id] ?? []),
                minGoodsGross: $row['min_goods_gross'] !== null ? (int) $row['min_goods_gross'] : null,
                startsAt: $row['starts_at'] !== null ? Time::parse((string) $row['starts_at']) : null,
                endsAt: $row['ends_at'] !== null ? Time::parse((string) $row['ends_at']) : null,
                usageLimit: $row['usage_limit'] !== null ? (int) $row['usage_limit'] : null,
                usedCount: (int) $row['used_count'],
                usageLimitPerCustomer: $row['usage_limit_per_customer'] !== null ? (int) $row['usage_limit_per_customer'] : null,
                firstOrderOnly: (int) $row['first_order_only'] === 1,
                loggedInOnly: (int) $row['logged_in_only'] === 1,
                isActive: (int) $row['is_active'] === 1,
            );
        }

        return $rules;
    }

    /**
     * @param list<int> $discountIds
     *
     * @return array<int, list<int>> discount id => target ids
     */
    private function targets(string $table, string $column, array $discountIds): array
    {
        $map = [];

        foreach ($this->db->table($table)->select('discount_id, ' . $column)->whereIn('discount_id', $discountIds)->get()->getResultArray() as $row) {
            $map[(int) $row['discount_id']][] = (int) $row[$column];
        }

        return $map;
    }

    /**
     * The categories with every category below them, cycle-safe.
     *
     * @param list<int> $categoryIds
     *
     * @return list<int>
     */
    private function withDescendants(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        if ($this->childrenOf === null) {
            $this->childrenOf = [];

            foreach ($this->db->table('categories')->select('id, parent_id')->where('parent_id IS NOT NULL', null, false)->get()->getResultArray() as $row) {
                $this->childrenOf[(int) $row['parent_id']][] = (int) $row['id'];
            }
        }

        $all   = [];
        $queue = $categoryIds;

        while ($queue !== []) {
            $id = array_shift($queue);

            if (in_array($id, $all, true)) {
                continue;
            }

            $all[] = $id;
            $queue = [...$queue, ...$this->childrenOf[$id] ?? []];
        }

        return $all;
    }
}
