<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\Database;
use IgniterShop\Catalog\Enums\Availability;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Search\Contracts\IndexerInterface;
use IgniterShop\Search\Libraries\Highlight;
use Override;

/**
 * Mirrors the storefront catalog into the `products` index: one document
 * per product and locale (`{productId}-{locale}`), filtered by `locale`
 * at search time. A locale without its own translation gets the default
 * locale's texts, as on the storefront.
 *
 * Only what a customer may see is indexed: active, not deleted products
 * with at least one live variant, and only categories that are active
 * together with every category above them.
 */
class ProductIndexer implements IndexerInterface
{
    public const string UID = 'products';

    /**
     * Products read per query while indexing everything.
     */
    private const int PAGE_SIZE = 200;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly string $defaultLocale;

    /**
     * @var list<string>
     */
    private readonly array $locales;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db            = $db ?? Database::connect();
        $this->defaultLocale = config('App')->defaultLocale;
        $this->locales       = array_values(config('App')->supportedLocales);
    }

    #[Override]
    public function indexUid(): string
    {
        return self::UID;
    }

    #[Override]
    public function primaryKey(): string
    {
        return 'id';
    }

    #[Override]
    public function searchableAttributes(): array
    {
        return ['name', 'skus', 'option_values', 'categories', 'short_description', 'description'];
    }

    #[Override]
    public function filterableAttributes(): array
    {
        return ['locale', 'product_id', 'category_ids', 'option_value_ids', 'price_min', 'in_stock', 'is_made_to_measure'];
    }

    #[Override]
    public function sortableAttributes(): array
    {
        return ['price_min', 'price_max', 'created_at'];
    }

    #[Override]
    public function exactAttributes(): array
    {
        // A SKU lookup must be precise: TEE-M never returns TEE-L.
        return ['skus'];
    }

    #[Override]
    public function extraSettings(): array
    {
        return [];
    }

    #[Override]
    public function documents(?Time $since = null): iterable
    {
        $lastId = 0;

        while (true) {
            $builder = $this->visibleProducts()
                ->select('p.id')
                ->where('p.id >', $lastId)
                ->orderBy('p.id', 'ASC')
                ->limit(self::PAGE_SIZE);

            if ($since instanceof Time) {
                $this->changedSince($builder, $since->toDateTimeString());
            }

            $ids = array_map(intval(...), array_column($builder->get()->getResultArray(), 'id'));

            if ($ids === []) {
                return;
            }

            yield from $this->build($ids);

            $lastId = $ids[count($ids) - 1];
        }
    }

    #[Override]
    public function documentsFor(array $entityIds): iterable
    {
        if ($entityIds === []) {
            return [];
        }

        $ids = array_map(intval(...), array_column(
            $this->visibleProducts()->select('p.id')->whereIn('p.id', $entityIds)->orderBy('p.id', 'ASC')->get()->getResultArray(),
            'id',
        ));

        return $ids === [] ? [] : $this->build($ids);
    }

    #[Override]
    public function documentIdsFor(array $entityIds): array
    {
        $ids = [];

        foreach ($entityIds as $productId) {
            foreach ($this->locales as $locale) {
                $ids[] = self::documentId($productId, $locale);
            }
        }

        return $ids;
    }

    public static function documentId(int $productId, string $locale): string
    {
        return $productId . '-' . $locale;
    }

    /**
     * Active, not deleted products that have a live variant.
     *
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function visibleProducts(): BaseBuilder
    {
        return $this->db->table('products p')
            ->where('p.status', ProductStatus::Active->value)
            ->where('p.deleted_at')
            ->whereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                ->select('product_id')
                ->from('product_variants')
                ->where('deleted_at'));
    }

    /**
     * The product, a variant or a translation changed since then.
     *
     * @param BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     */
    private function changedSince(BaseBuilder $builder, string $since): void
    {
        $builder->groupStart()
            ->where('p.updated_at >=', $since)
            ->orWhereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                ->select('product_id')->from('product_variants')->where('updated_at >=', $since))
            ->orWhereIn('p.id', static fn (BaseBuilder $subquery): BaseBuilder => $subquery
                ->select('product_id')->from('product_translations')->where('updated_at >=', $since))
            ->groupEnd();
    }

    /**
     * Documents of visible products, every locale.
     *
     * @param non-empty-list<int> $productIds
     *
     * @return list<array<string, mixed>>
     */
    private function build(array $productIds): array
    {
        $products = array_column(
            $this->db->table('products')->select('id, is_made_to_measure, created_at')->whereIn('id', $productIds)->get()->getResultArray(),
            null,
            'id',
        );
        $texts      = $this->productTexts($productIds);
        $variants   = $this->variants($productIds);
        $values     = $this->optionValues($productIds);
        $categories = $this->categories($productIds);
        $images     = $this->mainImages($productIds);
        $documents  = [];

        foreach ($productIds as $productId) {
            if (! isset($products[$productId], $variants[$productId], $texts[$productId][$this->defaultLocale])) {
                continue;
            }

            $prices  = array_column($variants[$productId], 'price');
            $inStock = array_filter($variants[$productId], static fn (array $variant): bool => $variant['in_stock']) !== [];

            foreach ($this->locales as $locale) {
                $text = $texts[$productId][$locale] ?? $texts[$productId][$this->defaultLocale];

                $documents[] = [
                    'id'                 => self::documentId($productId, $locale),
                    'product_id'         => $productId,
                    'locale'             => $locale,
                    'name'               => $text['name'],
                    'slug'               => $text['slug'],
                    'short_description'  => $text['short_description'],
                    'description'        => $text['description'],
                    'skus'               => array_column($variants[$productId], 'sku'),
                    'categories'         => $categories[$productId]['names'][$locale] ?? [],
                    'category_paths'     => $categories[$productId]['paths'][$locale] ?? [],
                    'category_ids'       => $categories[$productId]['ids'] ?? [],
                    'option_values'      => $values[$productId]['names'][$locale] ?? [],
                    'option_value_ids'   => $values[$productId]['ids'] ?? [],
                    'price_min'          => min($prices),
                    'price_max'          => max($prices),
                    'in_stock'           => $inStock,
                    'is_made_to_measure' => (int) $products[$productId]['is_made_to_measure'] === 1,
                    'created_at'         => self::timestamp($products[$productId]['created_at']),
                    'image_url'          => $images[$productId] ?? null,
                ];
            }
        }

        return $documents;
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, array<string, array{name: string, slug: string, short_description: string, description: string}>>
     */
    private function productTexts(array $productIds): array
    {
        $rows = $this->db->table('product_translations')
            ->select('product_id, locale, name, slug, short_description, description')
            ->whereIn('product_id', $productIds)
            ->get()
            ->getResultArray();

        $texts = [];

        foreach ($rows as $row) {
            $texts[(int) $row['product_id']][(string) $row['locale']] = [
                'name'              => self::clean($row['name']),
                'slug'              => (string) $row['slug'],
                'short_description' => self::clean($row['short_description']),
                'description'       => self::clean(service('richText')->toText((string) $row['description'])),
            ];
        }

        return $texts;
    }

    /**
     * Live variants: SKU, gross price in cents and whether it can ship now
     * (not tracked, or something on hand).
     *
     * @param list<int> $productIds
     *
     * @return array<int, non-empty-list<array{sku: string, price: int, in_stock: bool}>>
     */
    private function variants(array $productIds): array
    {
        $rows = $this->db->table('product_variants')
            ->select('product_id, sku, price_gross, track_stock, stock_on_hand, availability')
            ->whereIn('product_id', $productIds)
            ->where('deleted_at')
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $variants = [];

        foreach ($rows as $row) {
            $variants[(int) $row['product_id']][] = [
                'sku'   => (string) $row['sku'],
                'price' => (int) $row['price_gross'],
                // Made to order ships later, so it is not "in stock"
                'in_stock' => ! Availability::fromValue($row['availability'])->isMadeToOrder()
                    && ((int) $row['track_stock'] === 0 || (int) $row['stock_on_hand'] > 0),
            ];
        }

        return $variants;
    }

    /**
     * Option values of the live variants (sizes, colours), by id and by
     * name per locale.
     *
     * @param list<int> $productIds
     *
     * @return array<int, array{ids: list<int>, names: array<string, list<string>>}>
     */
    private function optionValues(array $productIds): array
    {
        $rows = $this->db->table('variant_option_values vov')
            ->distinct()
            ->select('v.product_id, vov.option_value_id, ov.position')
            ->join('product_variants v', 'v.id = vov.variant_id')
            ->join('option_values ov', 'ov.id = vov.option_value_id')
            ->whereIn('v.product_id', $productIds)
            ->where('v.deleted_at')
            ->orderBy('ov.position', 'ASC')
            // The selected column, not ov.id: MySQL sorts DISTINCT rows only by what they hold
            ->orderBy('vov.option_value_id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $names  = $this->translatedNames('option_value_translations', 'option_value_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['option_value_id'], $rows))));
        $values = [];

        foreach ($rows as $row) {
            $productId = (int) $row['product_id'];
            $valueId   = (int) $row['option_value_id'];

            $values[$productId]['ids'][] = $valueId;

            foreach ($this->locales as $locale) {
                $name = $names[$valueId][$locale] ?? null;

                if ($name !== null && ! in_array($name, $values[$productId]['names'][$locale] ?? [], true)) {
                    $values[$productId]['names'][$locale][] = $name;
                }
            }
        }

        return $values;
    }

    /**
     * Visible categories of each product: their ids together with every
     * category above them (so a filter on a parent finds the products of
     * its children), and names and "Parent > Child" paths per locale.
     *
     * @param list<int> $productIds
     *
     * @return array<int, array{ids: list<int>, names: array<string, list<string>>, paths: array<string, list<string>>}>
     */
    private function categories(array $productIds): array
    {
        $assigned = $this->db->table('product_categories')
            ->select('product_id, category_id')
            ->whereIn('product_id', $productIds)
            ->orderBy('position', 'ASC')
            ->get()
            ->getResultArray();

        if ($assigned === []) {
            return [];
        }

        $parents = $this->visibleCategoryParents();
        $names   = $this->translatedNames('category_translations', 'category_id', array_keys($parents));
        $result  = [];

        foreach ($assigned as $row) {
            $productId  = (int) $row['product_id'];
            $categoryId = (int) $row['category_id'];

            if (! array_key_exists($categoryId, $parents)) {
                continue;
            }

            $chain = [];

            for ($current = $categoryId; $current !== null; $current = $parents[$current]) {
                $chain[] = $current;
            }

            $chain = array_reverse($chain);

            $result[$productId]['ids'] = array_values(array_unique([...$result[$productId]['ids'] ?? [], ...$chain]));

            foreach ($this->locales as $locale) {
                $path = array_map(static fn (int $id): string => $names[$id][$locale] ?? '', $chain);

                $result[$productId]['names'][$locale][] = $path[count($path) - 1];
                $result[$productId]['paths'][$locale][] = implode(' > ', $path);
            }
        }

        return $result;
    }

    /**
     * Categories a customer may see (active, and so is every one above),
     * id => parent id. A cycle in corrupt data hides the categories in it.
     *
     * @return array<int, int|null>
     */
    private function visibleCategoryParents(): array
    {
        $nodes = [];

        foreach ($this->db->table('categories')->select('id, parent_id, is_active')->get()->getResultArray() as $row) {
            $nodes[(int) $row['id']] = [
                'parent' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'active' => (int) $row['is_active'] === 1,
            ];
        }

        $visible = [];

        foreach ($nodes as $id => $node) {
            $seen = [];

            for ($current = $id; $current !== null; $current = $nodes[$current]['parent']) {
                if (! isset($nodes[$current]) || ! $nodes[$current]['active'] || isset($seen[$current])) {
                    continue 2;
                }

                $seen[$current] = true;
            }

            $visible[$id] = $node['parent'];
        }

        return $visible;
    }

    /**
     * Name per owner and locale; a missing locale gets the default one's.
     *
     * @param list<int> $ownerIds
     *
     * @return array<int, array<string, string>>
     */
    private function translatedNames(string $table, string $ownerKey, array $ownerIds): array
    {
        if ($ownerIds === []) {
            return [];
        }

        $byOwner = [];

        foreach ($this->db->table($table)->select($ownerKey . ', locale, name')->whereIn($ownerKey, $ownerIds)->get()->getResultArray() as $row) {
            $byOwner[(int) $row[$ownerKey]][(string) $row['locale']] = self::clean($row['name']);
        }

        foreach ($byOwner as $ownerId => $names) {
            foreach ($this->locales as $locale) {
                if (! isset($names[$locale]) && isset($names[$this->defaultLocale])) {
                    $byOwner[$ownerId][$locale] = $names[$this->defaultLocale];
                }
            }
        }

        return $byOwner;
    }

    /**
     * URL of the smallest JPEG rendition of each product's main image.
     *
     * @param list<int> $productIds
     *
     * @return array<int, string>
     */
    private function mainImages(array $productIds): array
    {
        $renditions = new ImageRenditions();
        $urls       = [];

        foreach (model(ProductImageModel::class, false)->ofProducts($productIds) as $image) {
            if (isset($urls[$image->product_id])) {
                continue;
            }

            $widths = $renditions->widths($image->width);

            if ($widths !== []) {
                $urls[$image->product_id] = $renditions->url($image->path, $widths[0], ImageRenditions::JPEG);
            }
        }

        return $urls;
    }

    /**
     * Plain text: no tags, no highlight markers, collapsed whitespace.
     */
    private static function clean(mixed $text): string
    {
        $plain = Highlight::strip(strip_tags((string) $text));

        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    private static function timestamp(mixed $datetime): int
    {
        return is_string($datetime) && $datetime !== '' ? Time::parse($datetime)->getTimestamp() : 0;
    }
}
