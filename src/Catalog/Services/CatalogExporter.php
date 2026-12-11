<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Config\CategoryImages;
use IgniterShop\Catalog\Config\ProductImages;
use IgniterShop\Catalog\Contracts\CatalogSectionInterface;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Libraries\ImageProcessor;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Libraries\Slugger;

/**
 * Writes the catalog in the format CatalogImporter reads: categories,
 * options and products with their texts in every locale, variants, prices,
 * quantity prices, flags, the data of the product extensions (under
 * `extensions.<key>`), and the original files of the product and
 * category images. Moving a shop, restoring it or filling an empty one is
 * catalog:export here and catalog:import there.
 *
 * Only active products and active categories by default; with $all also
 * drafts, archived products and hidden categories. Documents are not
 * exported yet.
 *
 * The sections registered in Config\Catalog::$sections add the rest of
 * the shop (its settings and pictures, its content pages) under their own
 * keys, so one export directory brings up a whole shop.
 *
 * @internal
 */
final readonly class CatalogExporter
{
    /**
     * Where the image files go, relative to the export directory.
     */
    public const string IMAGES = 'images';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param list<CatalogSectionInterface>|null $sections the shop's settings, pages, …; default Config\Catalog::$sections
     */
    public function __construct(private ?array $sections = null)
    {
        $this->db = Database::connect();
    }

    /**
     * The catalog as an array for JSON, and the files to copy next to it.
     * With $sections also what the registered sections export (the shop's
     * settings, its pages, …), each under its own key.
     *
     * @return array{catalog: array<string, mixed>, files: array<string, string>} files: relative target => source path
     */
    public function export(bool $all = false, bool $sections = true): array
    {
        $files      = [];
        $categories = $this->categories($all, $files);
        $products   = $this->products($all, array_column($categories, 'key', 'id'), $files);

        $catalog = [
            'categories' => array_map(static function (array $category): array {
                unset($category['id']);

                return $category;
            }, array_values($categories)),
            'options'  => $this->options(),
            'products' => $products,
        ];

        foreach ($sections ? ($this->sections ?? config(Catalog::class)->sectionInstances()) : [] as $section) {
            $key = $section->key();

            if (isset($catalog[$key])) {
                continue;
            }

            $export = $section->export();

            if ($export['data'] !== []) {
                $catalog[$key] = $export['data'];
                $files += $export['files'];
            }
        }

        return [
            'catalog' => $catalog,
            'files'   => $files,
        ];
    }

    /**
     * Categories parents first, each with a key (its default-locale slug).
     *
     * @param array<string, string> $files
     *
     * @return array<int, array<string, mixed>>
     */
    private function categories(bool $all, array &$files): array
    {
        $builder = $this->db->table('categories')->orderBy('parent_id IS NOT NULL', '', false)->orderBy('position')->orderBy('id');

        if (! $all) {
            $builder->where('is_active', 1);
        }

        $rows         = $builder->get()->getResultArray();
        $translations = $this->translationsOf('category_translations', 'category_id', array_column($rows, 'id'), ['name', 'slug', 'description', 'meta_title', 'meta_description']);
        $default      = config('App')->defaultLocale;
        $processor    = new ImageProcessor(config(CategoryImages::class));
        $keys         = [];
        $categories   = [];

        // Parents before children, so the importer can link them
        $pending = $rows;

        while ($pending !== []) {
            $left = [];

            foreach ($pending as $row) {
                $id       = (int) $row['id'];
                $parentId = $row['parent_id'] === null ? null : (int) $row['parent_id'];

                if ($parentId !== null && ! isset($keys[$parentId])) {
                    // A child of a skipped (hidden) category is skipped too
                    if (! in_array($parentId, array_map(intval(...), array_column($pending, 'id')), true)) {
                        continue;
                    }

                    $left[] = $row;

                    continue;
                }

                $text = $translations[$id] ?? [];
                $key  = (string) ($text['slug'][$default] ?? ('category-' . $id));

                $category = ['id' => $id, 'key' => $key];

                if ($parentId !== null) {
                    $category['parent'] = $keys[$parentId];
                }

                $category += $text;

                if ((int) $row['is_business'] === 1) {
                    $category['business'] = true;
                }

                if ((int) $row['is_active'] === 0) {
                    $category['active'] = false;
                }

                $original = $row['image_path'] === null ? null : $processor->originalOf((string) $row['image_path']);

                if ($original !== null) {
                    $target            = self::IMAGES . '/categories/' . $key . '.' . pathinfo($original, PATHINFO_EXTENSION);
                    $files[$target]    = $original;
                    $category['image'] = $target;
                }

                $keys[$id]       = $key;
                $categories[$id] = $category;
            }

            if (count($left) === count($pending)) {
                break;
            }

            $pending = $left;
        }

        return $categories;
    }

    /**
     * Every option with its values, in their order.
     *
     * @return list<array<string, mixed>>
     */
    private function options(): array
    {
        $options = $this->db->table('options')->orderBy('position')->orderBy('id')->get()->getResultArray();
        $names   = $this->translationsOf('option_translations', 'option_id', array_column($options, 'id'), ['name']);
        $values  = $this->db->table('option_values')->orderBy('position')->orderBy('id')->get()->getResultArray();
        $vNames  = $this->translationsOf('option_value_translations', 'option_value_id', array_column($values, 'id'), ['name']);
        $result  = [];

        foreach ($options as $option) {
            $entry = ['code' => $option['code']] + ($names[(int) $option['id']] ?? []);

            foreach ($values as $value) {
                if ((int) $value['option_id'] !== (int) $option['id']) {
                    continue;
                }

                $item = ['code' => $value['code']] + ($vNames[(int) $value['id']] ?? []);

                if ($value['swatch'] !== null && $value['swatch'] !== '') {
                    $item['swatch'] = $value['swatch'];
                }

                $entry['values'][] = $item;
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param array<int, string>    $categoryKeys category id => key
     * @param array<string, string> $files
     *
     * @return list<array<string, mixed>>
     */
    private function products(bool $all, array $categoryKeys, array &$files): array
    {
        $builder = $this->db->table('products p')
            ->select('p.*, tc.code AS tax_class')
            ->join('tax_classes tc', 'tc.id = p.tax_class_id')
            ->where('p.deleted_at')
            ->orderBy('p.position')
            ->orderBy('p.id');

        if (! $all) {
            $builder->where('p.status', ProductStatus::Active->value);
        }

        $rows = $builder->get()->getResultArray();

        if ($rows === []) {
            return [];
        }

        $ids          = array_map(intval(...), array_column($rows, 'id'));
        $translations = $this->translationsOf('product_translations', 'product_id', $ids, ['name', 'badge', 'slug', 'short_description', 'description', 'specs', 'care_instructions', 'safety_info', 'meta_title', 'meta_description']);
        $variants     = $this->db->table('product_variants')->whereIn('product_id', $ids)->where('deleted_at')->orderBy('is_default', 'DESC')->orderBy('position')->orderBy('id')->get()->getResultArray();
        $variantIds   = array_map(intval(...), array_column($variants, 'id'));
        $tiers        = (new PriceTiers())->forVariants($variantIds);
        $chosen       = $this->chosenOptions($variantIds);
        $images       = $this->db->table('product_images')->whereIn('product_id', $ids)->orderBy('position')->orderBy('id')->get()->getResultArray();
        $links        = $this->db->table('product_categories')->whereIn('product_id', $ids)->orderBy('position')->get()->getResultArray();
        $processor    = new ImageProcessor(config(ProductImages::class));
        $extensions   = service('productExtensions');
        $products     = [];

        foreach ($rows as $row) {
            $id    = (int) $row['id'];
            $own   = array_values(array_filter($variants, static fn (array $variant): bool => (int) $variant['product_id'] === $id));
            $sku   = (string) ($own[0]['sku'] ?? '');
            $base  = Slugger::slugify($sku !== '' ? $sku : 'product-' . $id);
            $index = 0;

            $product = [
                'sku'             => $sku,
                'status'          => $row['status'],
                'tax_class'       => $row['tax_class'],
                'position'        => (int) $row['position'],
                'made_to_measure' => (int) $row['is_made_to_measure'] === 1,
            ] + ($translations[$id] ?? []);

            // What the product extensions store about it, each under its key
            $extended = $extensions->export($id);

            if ($extended !== []) {
                $product['extensions'] = $extended;
            }

            $product['categories'] = array_values(array_filter(array_map(
                static fn (array $link): ?string => $categoryKeys[(int) $link['category_id']] ?? null,
                array_filter($links, static fn (array $link): bool => (int) $link['product_id'] === $id),
            )));

            $byVariant = [];

            foreach ($images as $image) {
                if ((int) $image['product_id'] !== $id) {
                    continue;
                }

                $original = $processor->originalOf((string) $image['path']);

                if ($original === null) {
                    continue;
                }

                $target         = self::IMAGES . '/products/' . $base . '-' . (++$index) . '.' . pathinfo($original, PATHINFO_EXTENSION);
                $files[$target] = $original;
                $entry          = ['file' => $target];

                if ($image['kind'] !== ProductImage::PHOTO) {
                    $entry['kind'] = $image['kind'];
                }

                if ($image['alt'] !== null && $image['alt'] !== '') {
                    $entry['alt'] = $image['alt'];
                }

                $byVariant[$image['variant_id'] === null ? 0 : (int) $image['variant_id']][] = $entry;
            }

            $product['images'] = $byVariant[0] ?? [];

            foreach ($own as $variant) {
                $variantId = (int) $variant['id'];
                $entry     = [
                    'sku'          => $variant['sku'],
                    'price'        => Money::toEuros((int) $variant['price_gross'], '.'),
                    'stock'        => (int) $variant['track_stock'] === 1 ? (int) $variant['stock_on_hand'] : null,
                    'availability' => $variant['availability'],
                ];

                foreach (['gtin', 'weight_g', 'lead_time_days'] as $field) {
                    if ($variant[$field] !== null) {
                        $entry[$field] = $field === 'gtin' ? (string) $variant[$field] : (int) $variant[$field];
                    }
                }

                if (isset($chosen[$variantId])) {
                    $entry['options'] = $chosen[$variantId];
                }

                if (isset($tiers[$variantId])) {
                    $entry['tiers'] = array_map(static fn (array $tier): array => ['min' => $tier['min'], 'price' => Money::toEuros($tier['price'], '.')], $tiers[$variantId]);
                }

                if (isset($byVariant[$variantId])) {
                    $entry['images'] = $byVariant[$variantId];
                }

                $product['variants'][] = $entry;
            }

            $products[] = $product;
        }

        return $products;
    }

    /**
     * Option code => value code of each variant.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, array<string, string>>
     */
    private function chosenOptions(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = $this->db->table('variant_option_values vov')
            ->select('vov.variant_id, o.code AS option_code, ov.code AS value_code')
            ->join('option_values ov', 'ov.id = vov.option_value_id')
            ->join('options o', 'o.id = ov.option_id')
            ->whereIn('vov.variant_id', $variantIds)
            ->orderBy('o.position')
            ->get()
            ->getResultArray();

        $chosen = [];

        foreach ($rows as $row) {
            $chosen[(int) $row['variant_id']][(string) $row['option_code']] = (string) $row['value_code'];
        }

        return $chosen;
    }

    /**
     * field => locale => value for each owner, empty values left out.
     *
     * @param list<int|string> $ids
     * @param list<string>     $fields
     *
     * @return array<int, array<string, array<string, string>>>
     */
    private function translationsOf(string $table, string $key, array $ids, array $fields): array
    {
        if ($ids === []) {
            return [];
        }

        $result = [];
        // The shop's locales in their configured order, default first, so the output is stable
        $locales = array_values(array_unique([config('App')->defaultLocale, ...config('App')->supportedLocales]));
        $rows    = $this->db->table($table)->whereIn($key, $ids)->get()->getResultArray();
        $order   = array_flip($locales);
        usort($rows, static fn (array $a, array $b): int => ($order[$a['locale']] ?? 99) <=> ($order[$b['locale']] ?? 99));

        foreach ($rows as $row) {
            foreach ($fields as $field) {
                $value = $row[$field] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    $result[(int) $row[$key]][$field][(string) $row['locale']] = $value;
                }
            }
        }

        return $result;
    }
}
