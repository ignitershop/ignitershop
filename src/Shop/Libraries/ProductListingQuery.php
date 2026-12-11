<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Enums\Availability;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Shop\Enums\ProductSort;
use IgniterShop\Shop\ViewModels\ProductFilters;

/**
 * The database side of product listings: which active products a
 * category, a set of facet filters or a search text selects, in which
 * order, and what a listing can be filtered by. Returns product ids;
 * ProductCardFactory turns them into cards.
 *
 * @internal
 */
final readonly class ProductListingQuery
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(private VisibleCategoryTree $categories, private string $defaultLocale, ?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * One page of the active products, optionally only in some categories,
     * matching facet filters and a text. The text is matched in the names
     * and short descriptions of the locale and the default locale, and in
     * the SKUs.
     *
     * @param list<int>|null $categoryIds
     * @param int|null       $featuredIn  the category whose recommended order applies (ProductSort::Recommended)
     *
     * @return array{ids: list<int>, total: int}
     */
    public function page(?array $categoryIds, ?ProductFilters $filters, ?string $text, ProductSort $sort, string $locale, int $limit, int $offset, ?int $featuredIn = null): array
    {
        if ($categoryIds === []) {
            return ['ids' => [], 'total' => 0];
        }

        $total = $this->builder($categoryIds, null, $filters, $text, $locale)->countAllResults();
        $rows  = $this->builder($categoryIds, $sort, $filters, $text, $locale, $featuredIn)->limit($limit, $offset)->get()->getResultArray();

        return ['ids' => self::ids($rows), 'total' => $total];
    }

    /**
     * The newest active products, optionally only in some categories.
     *
     * @param list<int>|null $categoryIds
     *
     * @return list<int>
     */
    public function newest(?array $categoryIds, int $limit): array
    {
        return self::ids($this->builder($categoryIds, ProductSort::Newest)->limit($limit)->get()->getResultArray());
    }

    /**
     * What a category listing can be filtered by, without counts: the
     * option values of the live variants and the range of "from" prices.
     *
     * @param list<int> $categoryIds
     *
     * @return array{valueIds: list<int>, priceMin: int|null, priceMax: int|null}
     */
    public function facets(array $categoryIds): array
    {
        $rows = $categoryIds === [] ? [] : $this->builder($categoryIds, null)->get()->getResultArray();

        if ($rows === []) {
            return ['valueIds' => [], 'priceMin' => null, 'priceMax' => null];
        }

        $prices   = array_map(static fn (array $row): int => (int) $row['price_from'], $rows);
        $valueIds = $this->db->table('variant_option_values vov')
            ->distinct()
            ->select('vov.option_value_id')
            ->join('product_variants v', 'v.id = vov.variant_id')
            ->whereIn('v.product_id', self::ids($rows))
            ->where('v.deleted_at')
            ->get()
            ->getResultArray();

        return [
            'valueIds' => array_map(static fn (array $row): int => (int) $row['option_value_id'], $valueIds),
            'priceMin' => min($prices),
            'priceMax' => max($prices),
        ];
    }

    /**
     * Active products with at least one variant, optionally only those in
     * the given categories, matching the filters and a text, with the
     * cheapest variant price as price_from.
     *
     * @param list<int>|null   $categoryIds
     * @param ProductSort|null $sort        null for no ordering (counting)
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function builder(?array $categoryIds, ?ProductSort $sort, ?ProductFilters $filters = null, ?string $text = null, string $locale = '', ?int $featuredIn = null): BaseBuilder
    {
        // Look up what the filters need before the builder exists: the
        // connection keeps one list of table aliases, and any other query
        // run in between clears it, so `p.id` would get the table prefix.
        $resolved = $filters instanceof ProductFilters ? $this->resolveFilters($filters) : null;

        $builder = $this->db->table('products p')
            ->select('p.id, MIN(v.price_gross) AS price_from')
            ->join('product_variants v', 'v.product_id = p.id')
            ->where('p.status', ProductStatus::Active->value)
            ->where('p.deleted_at')
            ->where('v.deleted_at')
            ->groupBy(['p.id', 'p.position', 'p.created_at']);

        if ($categoryIds !== null) {
            $builder->whereIn(
                'p.id',
                static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                    ->select('product_id')
                    ->from('product_categories')
                    ->whereIn('category_id', $categoryIds),
            );
        }

        if ($filters instanceof ProductFilters && $resolved !== null) {
            self::applyFilters($builder, $filters, $resolved['categoryIds'], $resolved['valueGroups']);
        }

        if ($text !== null && $text !== '') {
            $locales = array_values(array_unique([$locale === '' ? $this->defaultLocale : $locale, $this->defaultLocale]));

            $builder->groupStart()
                ->whereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                    ->select('product_id')
                    ->from('product_translations')
                    ->whereIn('locale', $locales)
                    ->groupStart()
                    ->like('name', $text)
                    ->orLike('short_description', $text)
                    ->groupEnd())
                ->orWhereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                    ->select('product_id')
                    ->from('product_variants')
                    ->where('deleted_at')
                    ->like('sku', $text))
                ->groupEnd();
        }

        // Recommended: the products placed in the category itself in the
        // order the admin dragged them, then the rest (from subcategories)
        // by position, then newest first. Without a category it is by
        // position, then the newest first.
        if ($sort === ProductSort::Recommended && $featuredIn !== null) {
            // MariaDB does not let ORDER BY reuse an aggregate's alias in an
            // expression; products not placed in it sort after the others.
            $builder->join('product_categories featured', 'featured.product_id = p.id AND featured.category_id = ' . $featuredIn, 'left')
                ->orderBy('COALESCE(MIN(featured.sort_order), 4294967295)', 'ASC', false);
        }

        if ($sort === ProductSort::Recommended) {
            // Products keep position 0 until a shop sets one, so the default order stays the newest first
            $builder->orderBy('p.position', 'ASC');
        }

        match ($sort) {
            ProductSort::Recommended,
            ProductSort::Newest    => $builder->orderBy('p.created_at', 'DESC')->orderBy('p.id', 'DESC'),
            ProductSort::PriceAsc  => $builder->orderBy('price_from', 'ASC')->orderBy('p.id', 'DESC'),
            ProductSort::PriceDesc => $builder->orderBy('price_from', 'DESC')->orderBy('p.id', 'DESC'),
            null                   => $builder,
        };

        return $builder;
    }

    /**
     * The categories (with everything below them) and the option values
     * grouped by option that the filters select; null when not filtered.
     *
     * @return array{categoryIds: list<int>|null, valueGroups: list<list<int>>|null}
     */
    private function resolveFilters(ProductFilters $filters): array
    {
        $categoryIds = null;
        $valueGroups = null;

        if ($filters->categoryIds !== []) {
            $categoryIds = [];

            foreach ($filters->categoryIds as $categoryId) {
                $categoryIds = [...$categoryIds, ...$this->categories->withDescendants($categoryId)];
            }

            $categoryIds = $categoryIds === [] ? [0] : array_values(array_unique($categoryIds));
        }

        if ($filters->valueIds !== []) {
            $byOption = [];

            foreach ($this->db->table('option_values')->select('id, option_id')->whereIn('id', $filters->valueIds)->get()->getResultArray() as $row) {
                $byOption[(int) $row['option_id']][] = (int) $row['id'];
            }

            $valueGroups = $byOption === [] ? [[0]] : array_values($byOption);
        }

        return ['categoryIds' => $categoryIds, 'valueGroups' => $valueGroups];
    }

    /**
     * Categories: any of them or below them. Option values: AND between
     * options, OR within one (size M or L, and red). Price: the cheapest
     * live variant. In stock: a live variant, not made to order, that is
     * not tracked or has something on hand.
     *
     * @param list<int>|null                                                $categoryIds from resolveFilters()
     * @param list<list<int>>|null                                          $valueGroups from resolveFilters()
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     */
    private static function applyFilters(BaseBuilder $builder, ProductFilters $filters, ?array $categoryIds, ?array $valueGroups): void
    {
        if ($categoryIds !== null) {
            $builder->whereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                ->select('product_id')
                ->from('product_categories')
                ->whereIn('category_id', $categoryIds));
        }

        if ($valueGroups !== null) {
            foreach ($valueGroups as $valueIds) {
                $builder->whereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                    ->select('pv.product_id')
                    ->from('product_variants pv')
                    ->join('variant_option_values vov', 'vov.variant_id = pv.id')
                    ->where('pv.deleted_at')
                    ->whereIn('vov.option_value_id', $valueIds));
            }
        }

        if ($filters->inStock) {
            $builder->whereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                ->select('product_id')
                ->from('product_variants')
                ->where('deleted_at')
                ->where('availability', Availability::InStock->value)
                ->groupStart()
                ->where('track_stock', 0)
                ->orWhere('stock_on_hand >', 0)
                ->groupEnd());
        }

        if ($filters->priceMin !== null) {
            $builder->having('price_from >=', $filters->priceMin);
        }

        if ($filters->priceMax !== null) {
            $builder->having('price_from <=', $filters->priceMax);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<int>
     */
    private static function ids(array $rows): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }
}
