<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Generator;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Catalog\Libraries\Specs;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Feeds\Config\Feeds;
use IgniterShop\Feeds\Data\FeedItem;
use IgniterShop\Shop\Enums\StockState;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\CategoryView;

/**
 * The variants a feed lists, read in batches of products so a large
 * catalog never sits in memory at once.
 *
 * Only what a customer can buy goes in: active, not deleted products whose
 * main category (the first visible one) customers can see, and of those the
 * variants in stock or on backorder. Variants a shopping site would refuse
 * (no image, no price) and products without a visible category are counted
 * per reason in skipped(), for the admin.
 *
 * @internal
 */
final class FeedItemSource
{
    public const string NO_IMAGE    = 'no_image';
    public const string NO_PRICE    = 'no_price';
    public const string NO_CATEGORY = 'no_category';

    private readonly Feeds $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    private readonly StorefrontCatalog $catalog;
    private readonly ImageRenditions $renditions;
    private readonly string $locale;
    private readonly string $defaultLocale;
    private readonly string $brand;

    /**
     * @var array<string, array{count: int, examples: list<string>}>
     */
    private array $skipped = [];

    /**
     * Category names from the top down, per visible category; [] when hidden.
     *
     * @var array<int, list<string>>
     */
    private array $paths = [];

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?Feeds $config = null, ?BaseConnection $db = null, ?StorefrontCatalog $catalog = null)
    {
        $this->config        = $config ?? config(Feeds::class);
        $this->db            = $db ?? Database::connect();
        $this->catalog       = $catalog ?? new StorefrontCatalog();
        $this->renditions    = new ImageRenditions();
        $this->defaultLocale = config('App')->defaultLocale;
        $this->locale        = $this->config->locale !== '' ? $this->config->locale : $this->defaultLocale;
        $this->brand         = $this->config->brand !== '' ? $this->config->brand : (string) setting('Shop.name');
    }

    /**
     * @return Generator<int, FeedItem>
     */
    public function items(): Generator
    {
        $this->skipped = [];
        $batchSize     = max(1, $this->config->batchSize);
        $lastId        = 0;

        do {
            $ids = array_map(intval(...), array_column(
                $this->db->table('products')
                    ->select('id')
                    ->where('status', ProductStatus::Active->value)
                    ->where('deleted_at')
                    ->where('id >', $lastId)
                    ->orderBy('id', 'ASC')
                    ->limit($batchSize)
                    ->get()
                    ->getResultArray(),
                'id',
            ));

            if ($ids === []) {
                break;
            }

            $lastId = $ids[count($ids) - 1];

            foreach ($this->batch($ids) as $item) {
                yield $item;
            }
        } while (count($ids) === $batchSize);
    }

    /**
     * What the last run of items() left out: reason => count and some SKUs.
     *
     * @return array<string, array{count: int, examples: list<string>}>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * @param list<int> $productIds
     *
     * @return list<FeedItem>
     */
    private function batch(array $productIds): array
    {
        $texts      = $this->translations('product_translations', 'product_id', $productIds);
        $variants   = $this->variantsOf($productIds);
        $options    = $this->optionsOf(array_merge(...array_map(static fn (array $list): array => array_map(static fn (ProductVariant $variant): int => (int) $variant->id, $list), array_values($variants))));
        $images     = $this->imagesOf($productIds);
        $categories = $this->categoriesOf($productIds);
        $items      = [];

        foreach ($productIds as $productId) {
            if (! isset($texts[$productId], $variants[$productId])) {
                continue;
            }

            $path = $this->mainCategoryPath($categories[$productId] ?? []);

            if ($path === []) {
                foreach ($variants[$productId] as $variant) {
                    $this->skip(self::NO_CATEGORY, $variant->sku);
                }

                continue;
            }

            $text     = $texts[$productId];
            $name     = trim((string) $text['name']);
            $multiple = count($variants[$productId]) > 1;
            $specs    = array_values(array_filter(Specs::parse((string) ($text['specs'] ?? '')), static fn (array $spec): bool => $spec['name'] !== ''));
            $url      = url_to('shop-product', (string) $text['slug']);

            foreach ($variants[$productId] as $variant) {
                $stock = StockState::of($variant);

                if (! $stock->isPurchasable()) {
                    continue;
                }

                if ($variant->price_gross <= 0) {
                    $this->skip(self::NO_PRICE, $variant->sku);

                    continue;
                }

                $pictures = $this->imagesFor($images[$productId] ?? [], (int) $variant->id);

                if ($pictures === []) {
                    $this->skip(self::NO_IMAGE, $variant->sku);

                    continue;
                }

                $variantOptions = $options[(int) $variant->id] ?? [];
                $label          = implode(', ', array_map(static fn (array $option): string => $option['value'], $variantOptions));

                $items[] = new FeedItem(
                    productId: $productId,
                    variantId: (int) $variant->id,
                    sku: $variant->sku,
                    groupId: $multiple ? (string) $productId : null,
                    title: $multiple && $label !== '' ? lang('Feeds.variantTitle', [$name, $label], $this->locale) : $name,
                    productName: $name,
                    variantLabel: $label,
                    description: self::description($text, $name),
                    url: $url,
                    images: $pictures,
                    priceGross: $variant->price_gross,
                    compareAtGross: $variant->isDiscounted() ? $variant->compare_at_price_gross : null,
                    currency: $this->config->currency,
                    stock: $stock,
                    deliveryDays: $this->deliveryDays($stock, $variant->lead_time_days),
                    gtin: $variant->gtin !== null && trim($variant->gtin) !== '' ? trim($variant->gtin) : null,
                    brand: $this->brand,
                    categoryPath: $path,
                    colour: $this->colour($variantOptions),
                    weightGrams: $variant->weight_g,
                    options: array_map(static fn (array $option): array => ['name' => $option['name'], 'value' => $option['value']], $variantOptions),
                    specs: $specs,
                );
            }
        }

        return $items;
    }

    private function skip(string $reason, string $sku): void
    {
        $this->skipped[$reason] ??= ['count' => 0, 'examples' => []];
        $this->skipped[$reason]['count']++;

        if (count($this->skipped[$reason]['examples']) < $this->config->skippedExamples) {
            $this->skipped[$reason]['examples'][] = $sku;
        }
    }

    /**
     * The long description, else the short one, else the name: every
     * shopping site wants one.
     *
     * @param array<string, mixed> $text
     */
    private static function description(array $text, string $name): string
    {
        $long = service('richText')->toText((string) ($text['description'] ?? ''));

        foreach ([$long, $text['short_description'] ?? '', $name] as $candidate) {
            $candidate = trim(strip_tags((string) $candidate));

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Names of the categories down to the product's main category: the
     * first of its categories customers can see. [] when none is visible.
     *
     * @param list<int> $categoryIds in the product's order, the main one first
     *
     * @return list<string>
     */
    private function mainCategoryPath(array $categoryIds): array
    {
        foreach ($categoryIds as $categoryId) {
            $this->paths[$categoryId] ??= array_map(
                static fn (CategoryView $category): string => $category->name,
                $this->catalog->categoryTrail($categoryId, $this->locale),
            );

            if ($this->paths[$categoryId] !== []) {
                return $this->paths[$categoryId];
            }
        }

        return [];
    }

    /**
     * Value of the variant's colour option, when it has one.
     *
     * @param list<array{code: string, name: string, value: string}> $options
     */
    private function colour(array $options): ?string
    {
        $codes = array_map(strtolower(...), $this->config->colourOptions);

        foreach ($options as $option) {
            if (in_array(strtolower($option['code']), $codes, true) && $option['value'] !== '') {
                return $option['value'];
            }
        }

        return null;
    }

    /**
     * Largest JPEG of each image a variant shows: its own images first,
     * then those of the whole product. Images of other variants only when
     * there is nothing else.
     *
     * @param list<ProductImage> $images the product's images in display order
     *
     * @return list<string>
     */
    private function imagesFor(array $images, int $variantId): array
    {
        $own     = array_filter($images, static fn (ProductImage $image): bool => $image->variant_id === $variantId);
        $general = array_filter($images, static fn (ProductImage $image): bool => $image->variant_id === null);
        $chosen  = [...$own, ...$general];
        $chosen  = $chosen === [] ? $images : $chosen;
        $urls    = [];

        foreach ($chosen as $image) {
            $widths = $this->renditions->widths($image->width);

            if ($widths !== []) {
                $urls[] = $this->renditions->url($image->path, $widths[count($widths) - 1], ImageRenditions::JPEG);
            }
        }

        return $urls;
    }

    /**
     * Live variants per product, in their display order.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<ProductVariant>>
     */
    private function variantsOf(array $productIds): array
    {
        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)
            ->whereIn('product_id', $productIds)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $byProduct = [];

        foreach ($variants as $variant) {
            $byProduct[$variant->product_id][] = $variant;
        }

        return $byProduct;
    }

    /**
     * Option values per variant, options in their position order, with the
     * names in the feed's locale.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, list<array{code: string, name: string, value: string}>>
     */
    private function optionsOf(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = $this->db->table('variant_option_values')
            ->select('variant_option_values.variant_id, option_values.id AS value_id, options.id AS option_id, options.code AS option_code')
            ->join('option_values', 'option_values.id = variant_option_values.option_value_id')
            ->join('options', 'options.id = option_values.option_id')
            ->whereIn('variant_option_values.variant_id', $variantIds)
            ->orderBy('options.position', 'ASC')
            ->orderBy('options.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $names  = $this->translations('option_translations', 'option_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['option_id'], $rows))));
        $values = $this->translations('option_value_translations', 'option_value_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['value_id'], $rows))));
        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['variant_id']][] = [
                'code'  => (string) $row['option_code'],
                'name'  => trim((string) ($names[(int) $row['option_id']]['name'] ?? '')),
                'value' => trim((string) ($values[(int) $row['value_id']]['name'] ?? '')),
            ];
        }

        return $result;
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, list<ProductImage>>
     */
    private function imagesOf(array $productIds): array
    {
        $byProduct = [];

        foreach (model(ProductImageModel::class, false)->ofProducts($productIds) as $image) {
            $byProduct[$image->product_id][] = $image;
        }

        return $byProduct;
    }

    /**
     * Category ids per product, the main one (position 0) first.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<int>>
     */
    private function categoriesOf(array $productIds): array
    {
        $rows = $this->db->table('product_categories')
            ->select('product_id, category_id')
            ->whereIn('product_id', $productIds)
            ->orderBy('position', 'ASC')
            ->orderBy('category_id', 'ASC')
            ->get()
            ->getResultArray();

        $byProduct = [];

        foreach ($rows as $row) {
            $byProduct[(int) $row['product_id']][] = (int) $row['category_id'];
        }

        return $byProduct;
    }

    /**
     * Translation rows per owner id: the feed's locale, or the default
     * locale where it is missing.
     *
     * @param list<int> $ownerIds
     *
     * @return array<int, array<string, mixed>>
     */
    private function translations(string $table, string $ownerKey, array $ownerIds): array
    {
        if ($ownerIds === []) {
            return [];
        }

        $rows = $this->db->table($table)
            ->whereIn($ownerKey, $ownerIds)
            ->whereIn('locale', array_values(array_unique([$this->locale, $this->defaultLocale])))
            ->get()
            ->getResultArray();

        $byOwner = [];

        foreach ($rows as $row) {
            $ownerId = (int) $row[$ownerKey];

            if ($row['locale'] === $this->locale || ! isset($byOwner[$ownerId])) {
                $byOwner[$ownerId] = $row;
            }
        }

        return $byOwner;
    }

    /**
     * Days until a variant ships: 0 in stock; a made-to-order variant's own
     * lead time, else the configured backorder days.
     */
    private function deliveryDays(StockState $stock, ?int $leadTimeDays): int
    {
        if (! $stock->shipsLater()) {
            return 0;
        }

        return $stock === StockState::MadeToOrder && $leadTimeDays !== null ? $leadTimeDays : $this->config->backorderDays;
    }
}
