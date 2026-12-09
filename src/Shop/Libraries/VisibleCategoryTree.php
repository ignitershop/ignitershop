<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Enums\ProductStatus;

/**
 * The categories a customer may see: active, and so is every one above.
 * Read once per instance; the storefront asks it which categories exist,
 * how they nest, which lie in a section for businesses and which hold
 * products.
 *
 * @internal
 */
final class VisibleCategoryTree
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * Visible categories, id => node; null until first read.
     *
     * @var array<int, array{parent: int|null, position: int, business: bool}>|null
     */
    private ?array $nodes = null;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Every visible category. A cycle in corrupt data makes the
     * categories in it invisible. A category in a section for businesses,
     * or below one, is `business`.
     *
     * @return array<int, array{parent: int|null, position: int, business: bool}>
     */
    public function all(): array
    {
        if ($this->nodes !== null) {
            return $this->nodes;
        }

        $nodes = [];

        foreach ($this->db->table('categories')->select('id, parent_id, position, is_active, is_business')->get()->getResultArray() as $row) {
            $nodes[(int) $row['id']] = [
                'parent'      => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'position'    => (int) $row['position'],
                'is_active'   => (int) $row['is_active'] === 1,
                'is_business' => (int) $row['is_business'] === 1,
            ];
        }

        $visible = [];

        foreach ($nodes as $id => $node) {
            $current  = $id;
            $seen     = [];
            $business = false;

            while ($current !== null) {
                if (! isset($nodes[$current]) || ! $nodes[$current]['is_active'] || isset($seen[$current])) {
                    continue 2;
                }

                // A section for businesses covers everything below it
                $business       = $business || $nodes[$current]['is_business'];
                $seen[$current] = true;
                $current        = $nodes[$current]['parent'];
            }

            $visible[$id] = ['parent' => $node['parent'], 'position' => $node['position'], 'business' => $business];
        }

        return $this->nodes = $visible;
    }

    public function isVisible(int $categoryId): bool
    {
        return isset($this->all()[$categoryId]);
    }

    public function isBusiness(int $categoryId): bool
    {
        return $this->all()[$categoryId]['business'] ?? false;
    }

    public function hasBusinessSections(): bool
    {
        return array_filter($this->all(), static fn (array $node): bool => $node['business']) !== [];
    }

    /**
     * The visible categories outside every section for businesses, or null
     * when there is no such section (or nothing else).
     *
     * @return list<int>|null
     */
    public function retailScope(): ?array
    {
        $categories = $this->all();
        $retail     = array_keys(array_filter($categories, static fn (array $node): bool => ! $node['business']));

        return count($retail) < count($categories) && $retail !== [] ? $retail : null;
    }

    /**
     * The visible categories right below one, or the top level for null,
     * in their position order.
     *
     * @return list<int>
     */
    public function childIds(?int $parentId): array
    {
        $children = array_filter($this->all(), static fn (array $node): bool => $node['parent'] === $parentId);

        uksort($children, static fn (int $a, int $b): int => [$children[$a]['position'], $a] <=> [$children[$b]['position'], $b]);

        return array_keys($children);
    }

    /**
     * The visible categories from the top down to this one; empty when it
     * is not visible.
     *
     * @return list<int>
     */
    public function trailIds(int $categoryId): array
    {
        $visible = $this->all();
        $ids     = [];

        for ($id = $categoryId; $id !== null && isset($visible[$id]) && ! in_array($id, $ids, true); $id = $visible[$id]['parent']) {
            $ids[] = $id;
        }

        if ($ids === [] || $ids[0] !== $categoryId) {
            return [];
        }

        return array_reverse($ids);
    }

    /**
     * A visible category and every visible category below it.
     *
     * @return list<int>
     */
    public function withDescendants(int $categoryId): array
    {
        $visible = $this->all();

        if (! isset($visible[$categoryId])) {
            return [];
        }

        $childrenOf = [];

        foreach ($visible as $id => $node) {
            if ($node['parent'] !== null) {
                $childrenOf[$node['parent']][] = $id;
            }
        }

        $ids   = [];
        $queue = [$categoryId];

        while ($queue !== []) {
            $id = array_shift($queue);

            if (in_array($id, $ids, true)) {
                continue;
            }

            $ids[] = $id;
            $queue = [...$queue, ...$childrenOf[$id] ?? []];
        }

        return $ids;
    }

    /**
     * Visible categories with at least one active product, in them or in a
     * category below them.
     *
     * @return list<int>
     */
    public function withProducts(): array
    {
        $visible = $this->all();

        if ($visible === []) {
            return [];
        }

        $rows = $this->db->table('product_categories pc')
            ->distinct()
            ->select('pc.category_id')
            ->join('products p', 'p.id = pc.product_id')
            ->where('p.status', ProductStatus::Active->value)
            ->where('p.deleted_at')
            ->whereIn('pc.category_id', array_keys($visible))
            ->get()
            ->getResultArray();

        $filled = [];

        foreach ($rows as $row) {
            // The category and every one above it
            for ($id = (int) $row['category_id']; $id !== null && isset($visible[$id]) && ! isset($filled[$id]); $id = $visible[$id]['parent']) {
                $filled[$id] = true;
            }
        }

        $ids = array_keys($filled);
        sort($ids);

        return $ids;
    }

    /**
     * The product's main category: the first of its categories
     * (product_categories.position 0 is the one the admin marked as main)
     * that customers can see. Null when none is visible.
     */
    public function primaryOf(int $productId): ?int
    {
        $visible = $this->all();
        $rows    = $this->db->table('product_categories')
            ->select('category_id')
            ->where('product_id', $productId)
            ->orderBy('position', 'ASC')
            ->orderBy('category_id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            if (isset($visible[(int) $row['category_id']])) {
                return (int) $row['category_id'];
            }
        }

        return null;
    }

    /**
     * Of the given products, those whose main category (the first visible
     * one) lies in a section for businesses.
     *
     * @param list<int> $productIds
     *
     * @return list<int>
     */
    public function inBusinessSections(array $productIds): array
    {
        $visible = $this->all();
        $main    = [];

        foreach ($this->db->table('product_categories')->select('product_id, category_id')->whereIn('product_id', $productIds)->orderBy('position', 'ASC')->orderBy('category_id', 'ASC')->get()->getResultArray() as $row) {
            $productId = (int) $row['product_id'];

            if (! isset($main[$productId]) && isset($visible[(int) $row['category_id']])) {
                $main[$productId] = $visible[(int) $row['category_id']]['business'];
            }
        }

        return array_keys(array_filter($main));
    }
}
