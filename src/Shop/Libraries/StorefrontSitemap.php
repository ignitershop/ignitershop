<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Enums\ProductStatus;

/**
 * Every product and category page a customer can open, with its slug per
 * locale and its last change, for the sitemap (CatalogSitemapProvider).
 *
 * @internal
 */
final readonly class StorefrontSitemap
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(private CatalogTexts $texts, private VisibleCategoryTree $categories, private CategoryPaths $paths, ?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Every active product with a live variant; the last change is that of
     * the product, its texts or its variants (Y-m-d H:i:s, or null).
     *
     * @return list<array{slugs: array<string, string>, updatedAt: string|null}>
     */
    public function products(): array
    {
        $rows = $this->db->table('products p')
            ->select('p.id, p.updated_at, MAX(v.updated_at) AS variant_updated_at')
            ->join('product_variants v', 'v.product_id = p.id')
            ->where('p.status', ProductStatus::Active->value)
            ->where('p.deleted_at')
            ->where('v.deleted_at')
            ->groupBy(['p.id', 'p.updated_at'])
            ->orderBy('p.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $slugs   = $this->texts->slugsOf('product_translations', 'product_id', array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $entries = [];

        foreach ($rows as $row) {
            $texts = $slugs[(int) $row['id']] ?? [];

            if ($texts === []) {
                continue;
            }

            $entries[] = [
                'slugs'     => array_map(static fn (array $entry): string => $entry['slug'], $texts),
                'updatedAt' => self::latest($row['updated_at'], $row['variant_updated_at'], ...array_column($texts, 'updatedAt')),
            ];
        }

        return $entries;
    }

    /**
     * Every visible category with products, in the same shape as products(); the "slugs" are the paths of the category's URL.
     *
     * @return list<array{slugs: array<string, string>, updatedAt: string|null}>
     */
    public function categories(): array
    {
        // Empty categories are noindex (CategoryController): leave them out
        $ids = $this->categories->withProducts();

        if ($ids === []) {
            return [];
        }

        $updated = array_column(
            $this->db->table('categories')->select('id, updated_at')->whereIn('id', $ids)->get()->getResultArray(),
            'updated_at',
            'id',
        );
        $slugs   = $this->texts->slugsOf('category_translations', 'category_id', $ids);
        $entries = [];

        foreach ($ids as $id) {
            $texts = $slugs[$id] ?? [];

            if ($texts === []) {
                continue;
            }

            $paths = $this->paths->pathsIn($id, array_map(static fn (array $entry): string => $entry['slug'], $texts));

            if ($paths === []) {
                continue;
            }

            $entries[] = [
                'slugs'     => $paths,
                'updatedAt' => self::latest($updated[$id] ?? null, ...array_column($texts, 'updatedAt')),
            ];
        }

        return $entries;
    }

    /**
     * The latest of some DATETIME strings; they sort as text.
     */
    private static function latest(mixed ...$dates): ?string
    {
        $dates = array_filter($dates, static fn (mixed $date): bool => is_string($date) && $date !== '');

        return $dates === [] ? null : max($dates);
    }
}
