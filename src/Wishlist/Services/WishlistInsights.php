<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;

/**
 * What visitors like: products ranked by the number of lists holding them,
 * split into lists of accounts and of guests, and how many of those
 * customers may be e-mailed an offer.
 *
 * Only customers who gave marketing consent, were not erased and have an
 * account count as reachable; guests are counted but never reachable.
 *
 * @internal
 */
final readonly class WishlistInsights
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
     * A page of products by popularity. With $days only products saved in
     * the last $days days count (0: all time).
     *
     * @return array{rows: list<array{product_id: int, name: string, sku: string|null, lists: int, members: int, guests: int, last_saved: string|null, reachable: int}>, total: int}
     */
    public function ranking(int $days, int $page, int $perPage, string $locale): array
    {
        $total = (int) ($this->items($days)->select('COUNT(DISTINCT wi.product_id) AS total', false)->get()->getRowArray()['total'] ?? 0);

        $rows = $this->items($days)
            ->select('wi.product_id')
            ->select('COUNT(*) AS lists', false)
            ->select('SUM(CASE WHEN w.user_id IS NULL THEN 0 ELSE 1 END) AS members', false)
            ->select('SUM(CASE WHEN w.user_id IS NULL THEN 1 ELSE 0 END) AS guests', false)
            ->select('MAX(wi.created_at) AS last_saved', false)
            ->groupBy('wi.product_id')
            ->orderBy('lists', 'DESC')
            ->orderBy('last_saved', 'DESC')
            ->orderBy('wi.product_id', 'DESC')
            ->limit($perPage, max(0, $page - 1) * $perPage)
            ->get()
            ->getResultArray();

        $ids       = array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
        $names     = $this->names($ids, $locale);
        $skus      = $this->skus($ids);
        $reachable = $this->reachable($ids);

        return [
            'rows' => array_map(static fn (array $row): array => [
                'product_id' => (int) $row['product_id'],
                'name'       => $names[(int) $row['product_id']] ?? '#' . $row['product_id'],
                'sku'        => $skus[(int) $row['product_id']] ?? null,
                'lists'      => (int) $row['lists'],
                'members'    => (int) $row['members'],
                'guests'     => (int) $row['guests'],
                'last_saved' => $row['last_saved'] === null ? null : (string) $row['last_saved'],
                'reachable'  => $reachable[(int) $row['product_id']] ?? 0,
            ], $rows),
            'total' => $total,
        ];
    }

    /**
     * Lists holding the product now.
     */
    public function countForProduct(int $productId): int
    {
        return $this->db->table('wishlist_items')->where('product_id', $productId)->countAllResults();
    }

    /**
     * Customers per product who may get an offer e-mail.
     *
     * @param list<int> $productIds
     *
     * @return array<int, int> product id => customers
     */
    public function reachable(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->recipientsQuery()
            ->select('wi.product_id')
            ->select('COUNT(DISTINCT w.user_id) AS customers', false)
            ->whereIn('wi.product_id', $productIds)
            ->groupBy('wi.product_id')
            ->get()
            ->getResultArray();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['product_id']] = (int) $row['customers'];
        }

        return $counts;
    }

    /**
     * The customers who may be e-mailed an offer for the product: one per
     * account (its oldest customer record with consent), with the language
     * of their list.
     *
     * @return list<array{customer_id: int, locale: string}>
     */
    public function recipients(int $productId): array
    {
        $rows = $this->recipientsQuery()
            ->select('MIN(c.id) AS customer_id, MAX(w.locale) AS locale', false)
            ->where('wi.product_id', $productId)
            ->groupBy('w.user_id')
            ->orderBy('customer_id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'customer_id' => (int) $row['customer_id'],
            'locale'      => (string) $row['locale'],
        ], $rows);
    }

    /**
     * Whether the customer may get an offer for the product now: marketing
     * consent, not erased, and the product still on their account's list.
     */
    public function mayEmail(int $customerId, int $productId): bool
    {
        return $this->recipientsQuery()->where('c.id', $customerId)->where('wi.product_id', $productId)->countAllResults() > 0;
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, string> product id => name
     */
    public function names(array $productIds, string $locale): array
    {
        if ($productIds === []) {
            return [];
        }

        $default = config('App')->defaultLocale;
        $rows    = $this->db->table('products p')
            ->select('p.id, COALESCE(t.name, td.name) AS name')
            ->join('product_translations t', 't.product_id = p.id AND t.locale = ' . $this->db->escape($locale), 'left')
            ->join('product_translations td', 'td.product_id = p.id AND td.locale = ' . $this->db->escape($default), 'left')
            ->whereIn('p.id', $productIds)
            ->get()
            ->getResultArray();

        $names = [];

        foreach ($rows as $row) {
            $names[(int) $row['id']] = (string) ($row['name'] ?? '#' . $row['id']);
        }

        return $names;
    }

    /**
     * Lists of accounts holding a product, joined to the account's
     * customer records that may be e-mailed.
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function recipientsQuery(): BaseBuilder
    {
        return $this->db->table('wishlist_items wi')
            ->join('wishlists w', 'w.id = wi.wishlist_id')
            ->join('customers c', 'c.user_id = w.user_id')
            ->where('w.user_id IS NOT NULL', null, false)
            ->where('c.marketing_consent_at IS NOT NULL', null, false)
            ->where('c.anonymised_at')
            ->where('c.deleted_at');
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function items(int $days): BaseBuilder
    {
        $builder = $this->db->table('wishlist_items wi')->join('wishlists w', 'w.id = wi.wishlist_id');

        if ($days > 0) {
            $builder->where('wi.created_at >=', Time::now()->subDays($days)->toDateTimeString());
        }

        return $builder;
    }

    /**
     * The SKU of each product's default variant.
     *
     * @param list<int> $productIds
     *
     * @return array<int, string>
     */
    private function skus(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->table('product_variants')
            ->select('product_id, sku')
            ->whereIn('product_id', $productIds)
            ->where('deleted_at')
            ->orderBy('is_default', 'DESC')
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $skus = [];

        foreach ($rows as $row) {
            $skus[(int) $row['product_id']] ??= (string) $row['sku'];
        }

        return $skus;
    }
}
