<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Models\ProductImageModel;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductTranslationModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Makes a draft copy of a product, to start a similar one from it.
 *
 * The copy gets the translations (the name marked as a copy, new slugs),
 * the variants with new SKUs (SKU-COPY, SKU-COPY2, …), their option values
 * and quantity prices, the categories in the same order and what the
 * product extensions copy. Stock starts
 * at zero and GTINs stay empty: both belong to the physical goods, not to
 * the description. Images are processed again from the stored originals,
 * so the copy never shares a file with the source.
 *
 * @internal
 */
final readonly class ProductDuplicator
{
    use RunsInTransaction;

    public const string SKU_SUFFIX = '-COPY';

    /**
     * Translated fields copied as they are (name and slug are made anew).
     *
     * @var list<string>
     */
    private const array COPIED_FIELDS = ['badge', 'short_description', 'description', 'specs', 'meta_title', 'meta_description', 'safety_info', 'care_instructions'];

    private const int NAME_LENGTH = 191;
    private const int SKU_LENGTH  = 64;

    private ProductService $products;
    private ProductImageService $images;
    private PriceTiers $tiers;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?ProductService $products = null, ?ProductImageService $images = null, ?PriceTiers $tiers = null)
    {
        $this->products = $products ?? new ProductService();
        $this->images   = $images ?? new ProductImageService();
        $this->tiers    = $tiers ?? new PriceTiers();
        $this->db       = Database::connect();
    }

    /**
     * @return int the id of the copy
     *
     * @throws CatalogValidationException
     */
    public function duplicate(int $productId): int
    {
        $product = $this->db->table('products')->where('id', $productId)->get()->getRowArray();

        if ($product === null) {
            throw CatalogValidationException::withErrors(['product' => lang('Catalog.admin.productTools.notFound')]);
        }

        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)
            ->where('product_id', $productId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        if ($variants === []) {
            throw CatalogValidationException::withErrors(['product' => lang('Catalog.admin.productTools.notFound')]);
        }

        [$copyId, $variantMap] = $this->transaction($this->db, fn (): array => $this->copyRecords($productId, $product, $variants));

        $this->copyImages($productId, $copyId, $variantMap);

        return $copyId;
    }

    /**
     * A free SKU for the copy of a variant: SKU-COPY, then SKU-COPY2, …,
     * shortened so it stays within the column. Soft-deleted variants
     * count, as the column is unique.
     */
    public function copySku(string $sku): string
    {
        for ($number = 1;; $number++) {
            $suffix    = self::SKU_SUFFIX . ($number === 1 ? '' : (string) $number);
            $candidate = substr($sku, 0, self::SKU_LENGTH - strlen($suffix)) . $suffix;

            if ($this->db->table('product_variants')->where('sku', $candidate)->countAllResults() === 0) {
                return $candidate;
            }
        }
    }

    /**
     * @param array<string, mixed> $product  the source row
     * @param list<ProductVariant> $variants the default one first
     *
     * @return array{int, array<int, int>} the copy's id and source variant id => copied variant id
     */
    private function copyRecords(int $productId, array $product, array $variants): array
    {
        $translations = $this->translations($productId);
        $default      = config('App')->defaultLocale;

        if (! isset($translations[$default])) {
            throw CatalogValidationException::withErrors(['product' => lang('Catalog.validation.defaultLocaleRequired', [$default])]);
        }

        $source = array_shift($variants);
        $copyId = $this->products->create(
            [
                'tax_class_id' => (int) $product['tax_class_id'],
                'status'       => ProductStatus::Draft->value,
                'position'     => (int) $product['position'],
            ],
            [$default => $translations[$default]],
            $this->variantFields($source),
        );

        if ((int) $product['is_made_to_measure'] === 1) {
            model(ProductModel::class, false)->update($copyId, ['is_made_to_measure' => 1]);
        }

        // What the product extensions store about it (Config\Catalog::$productExtensions)
        service('productExtensions')->duplicate($productId, $copyId);

        foreach ($translations as $locale => $fields) {
            if ($locale !== $default) {
                $this->products->saveTranslation($copyId, $locale, $fields);
            }
        }

        $variantMap = [(int) $source->id => (int) model(ProductVariantModel::class, false)->defaultFor($copyId)?->id];

        foreach ($variants as $variant) {
            $variantMap[(int) $variant->id] = $this->products->addVariant($copyId, $this->variantFields($variant));
        }

        $this->copyOptionValues($variantMap);

        foreach ($this->tiers->forVariants(array_keys($variantMap)) as $variantId => $tiers) {
            $this->tiers->save($variantMap[$variantId], $tiers);
        }

        $categoryIds = array_map(
            static fn (array $row): int => (int) $row['category_id'],
            $this->db->table('product_categories')->select('category_id')->where('product_id', $productId)->orderBy('position', 'ASC')->get()->getResultArray(),
        );

        if ($categoryIds !== []) {
            $this->products->setCategories($copyId, $categoryIds);
        }

        return [$copyId, $variantMap];
    }

    /**
     * The source's translations as fields for the copy, locale => fields.
     *
     * @return array<string, array<string, mixed>>
     */
    private function translations(int $productId): array
    {
        $rows         = model(ProductTranslationModel::class, false)->where('product_id', $productId)->findAll();
        $translations = [];

        foreach ($rows as $row) {
            $locale = (string) $row->locale;

            if (! in_array($locale, config('App')->supportedLocales, true)) {
                continue;
            }

            $fields = ['name' => $this->copyName((string) $row->name, $locale), 'slug' => ''];

            foreach (self::COPIED_FIELDS as $field) {
                $fields[$field] = $row->{$field} ?? null;
            }

            $translations[$locale] = $fields;
        }

        return $translations;
    }

    /**
     * "Tričko" => "Tričko (kópia)", in the locale's own words, shortened
     * to fit the column.
     */
    private function copyName(string $name, string $locale): string
    {
        $copy = (string) lang('Catalog.admin.productTools.copyName', [$name], $locale);
        $over = mb_strlen($copy) - self::NAME_LENGTH;

        if ($over <= 0) {
            return $copy;
        }

        return (string) lang('Catalog.admin.productTools.copyName', [mb_substr($name, 0, max(1, mb_strlen($name) - $over))], $locale);
    }

    /**
     * @return array<string, mixed>
     */
    private function variantFields(ProductVariant $variant): array
    {
        return [
            'sku'                    => $this->copySku($variant->sku),
            'price_gross'            => $variant->price_gross,
            'compare_at_price_gross' => $variant->compare_at_price_gross,
            'stock_on_hand'          => 0,
            'track_stock'            => $variant->track_stock ? 1 : 0,
            'allow_backorder'        => $variant->allow_backorder ? 1 : 0,
            'weight_g'               => $variant->weight_g,
            'position'               => $variant->position,
        ];
    }

    /**
     * @param array<int, int> $variantMap source variant id => copied variant id
     */
    private function copyOptionValues(array $variantMap): void
    {
        $rows = $this->db->table('variant_option_values')->whereIn('variant_id', array_keys($variantMap))->get()->getResultArray();

        if ($rows === []) {
            return;
        }

        $this->db->table('variant_option_values')->insertBatch(array_map(static fn (array $row): array => [
            'variant_id'      => $variantMap[(int) $row['variant_id']],
            'option_value_id' => (int) $row['option_value_id'],
        ], $rows));
    }

    /**
     * Processes the source's images again for the copy, in the same order
     * and for the matching variants. An image whose original is gone is
     * left out rather than failing the whole copy.
     *
     * @param array<int, int> $variantMap
     */
    private function copyImages(int $productId, int $copyId, array $variantMap): void
    {
        foreach (model(ProductImageModel::class, false)->ofProducts([$productId]) as $image) {
            try {
                $this->images->copy($image, $copyId, $image->variant_id === null ? null : ($variantMap[$image->variant_id] ?? null));
            } catch (CatalogValidationException $e) {
                log_message('warning', 'Image {id} not copied to product {copy}: {message}', [
                    'id'      => $image->id,
                    'copy'    => $copyId,
                    'message' => implode(' ', $e->getErrors()),
                ]);
            }
        }
    }
}
