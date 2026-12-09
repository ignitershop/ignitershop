<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use Config\Database;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\PriceAdjustment;
use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductTranslationModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Writes to the catalog that span more than one table.
 *
 * Every method runs in a transaction and throws CatalogValidationException
 * with field errors when input is refused, so either all of it is saved or
 * none of it is.
 *
 * @internal
 */
final readonly class ProductService
{
    use RunsInTransaction;

    private ProductModel $products;
    private ProductTranslationModel $translations;
    private ProductVariantModel $variants;
    private TranslationWriter $writer;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(
        ?ProductModel $products = null,
        ?ProductTranslationModel $translations = null,
        ?ProductVariantModel $variants = null,
        ?TranslationWriter $writer = null,
    ) {
        $this->products     = $products ?? model(ProductModel::class, false);
        $this->translations = $translations ?? model(ProductTranslationModel::class, false);
        $this->variants     = $variants ?? model(ProductVariantModel::class, false);
        $this->writer       = $writer ?? new TranslationWriter();
        $this->db           = Database::connect();
    }

    /**
     * Creates a product with its translations and its default variant.
     *
     * The default-locale translation is required. A missing slug is
     * generated from the name.
     *
     * @param array{tax_class_id: int, status?: string, position?: int} $product
     * @param array<string, array<string, mixed>>                       $translations   locale => name, slug, description, …
     * @param array<string, mixed>                                      $defaultVariant sku, price_gross, stock_on_hand, …
     * @param StockReason                                               $stockReason    what the movement of a starting stock is recorded as
     *
     * @return int the product id
     *
     * @throws CatalogValidationException
     */
    public function create(array $product, array $translations, array $defaultVariant, StockReason $stockReason = StockReason::Manual, ?int $userId = null): int
    {
        $defaultLocale = config('App')->defaultLocale;

        if (! isset($translations[$defaultLocale])) {
            throw CatalogValidationException::withErrors([
                'translations' => lang('Catalog.validation.defaultLocaleRequired', [$defaultLocale]),
            ]);
        }

        return $this->transaction($this->db, function () use ($product, $translations, $defaultVariant, $stockReason, $userId): int {
            $productId = $this->products->insert([
                'tax_class_id' => $product['tax_class_id'],
                'status'       => $product['status'] ?? ProductStatus::Draft->value,
                'position'     => $product['position'] ?? 0,
            ]);

            if ($productId === false) {
                throw CatalogValidationException::withErrors($this->products->errors());
            }

            $productId = (int) $productId;

            foreach ($translations as $locale => $fields) {
                $this->writer->save($this->translations, 'product_id', $productId, (string) $locale, $fields);
            }

            $this->insertVariant($productId, array_merge($defaultVariant, ['is_default' => 1]), $stockReason, $userId);

            return $productId;
        });
    }

    /**
     * Removes one (non-default) locale of a product.
     *
     * @throws CatalogValidationException for the default locale
     */
    public function deleteTranslation(int $productId, string $locale): void
    {
        $this->transaction($this->db, function () use ($productId, $locale): void {
            $this->writer->delete($this->translations, 'product_id', $productId, $locale);
        });
    }

    /**
     * Adds or updates one locale of a product.
     *
     * @param array<string, mixed> $fields name, slug, description, …
     *
     * @throws CatalogValidationException
     */
    public function saveTranslation(int $productId, string $locale, array $fields): void
    {
        $this->transaction($this->db, function () use ($productId, $locale, $fields): void {
            $this->writer->save($this->translations, 'product_id', $productId, $locale, $fields);
        });
    }

    /**
     * Adds a further (non-default) variant to a product.
     *
     * @param array<string, mixed> $variant     sku, price_gross, stock_on_hand, …
     * @param StockReason          $stockReason what the movement of a starting stock is recorded as
     *
     * @return int the variant id
     *
     * @throws CatalogValidationException
     */
    public function addVariant(int $productId, array $variant, StockReason $stockReason = StockReason::Manual, ?int $userId = null): int
    {
        return $this->transaction($this->db, fn (): int => $this->insertVariant($productId, array_merge($variant, ['is_default' => 0]), $stockReason, $userId));
    }

    /**
     * Replaces the option values a variant is made of: at most one value
     * per option, and the value must belong to the option it was chosen for.
     *
     * @param array<int, int> $chosen option id => option value id
     *
     * @throws CatalogValidationException
     */
    public function setOptionValues(int $variantId, array $chosen): void
    {
        if ($chosen !== []) {
            $optionOf = array_column(
                $this->db->table('option_values')->select('id, option_id')->whereIn('id', array_values($chosen))->get()->getResultArray(),
                'option_id',
                'id',
            );

            foreach ($chosen as $optionId => $valueId) {
                if ((int) ($optionOf[$valueId] ?? 0) !== $optionId) {
                    throw CatalogValidationException::withErrors(['options.' . $optionId => lang('Catalog.admin.variants.optionMismatch')]);
                }
            }
        }

        $this->transaction($this->db, function () use ($variantId, $chosen): void {
            $this->db->table('variant_option_values')->where('variant_id', $variantId)->delete();

            if ($chosen !== []) {
                $this->db->table('variant_option_values')->insertBatch(array_map(
                    static fn (int $valueId): array => ['variant_id' => $variantId, 'option_value_id' => $valueId],
                    array_values($chosen),
                ));
            }
        });
    }

    /**
     * Sets a variant's gross price. ProductVariantModel records the change
     * in price_history.
     *
     * @throws CatalogValidationException
     */
    public function changePrice(int $variantId, int $priceGross): void
    {
        $this->transaction($this->db, function () use ($variantId, $priceGross): void {
            if ($this->variants->update($variantId, ['price_gross' => $priceGross]) === false) {
                throw CatalogValidationException::withErrors($this->variants->errors());
            }
        });
    }

    /**
     * Changes the price of every variant of the products (a bulk action),
     * each through changePrice(), so the price history records it. A
     * variant whose price comes out the same is skipped.
     *
     * @param list<int> $productIds
     *
     * @return array{changed: int, skipped: int} counts of variants
     *
     * @throws CatalogValidationException
     */
    public function adjustPrices(array $productIds, PriceAdjustment $adjustment): array
    {
        if ($productIds === []) {
            return ['changed' => 0, 'skipped' => 0];
        }

        return $this->transaction($this->db, function () use ($productIds, $adjustment): array {
            /** @var list<ProductVariant> $variants */
            $variants = $this->variants->whereIn('product_id', $productIds)->orderBy('id', 'ASC')->findAll();
            $changed  = 0;

            foreach ($variants as $variant) {
                $price = $adjustment->apply($variant->price_gross);

                if ($price !== $variant->price_gross) {
                    $this->changePrice((int) $variant->id, $price);
                    $changed++;
                }
            }

            return ['changed' => $changed, 'skipped' => count($variants) - $changed];
        });
    }

    /**
     * Sets a product's status. Archiving also soft-deletes the product, so
     * it leaves the shop and the default list but its orders keep it; any
     * other status brings an archived product back.
     *
     * @return bool whether anything changed
     *
     * @throws CatalogValidationException for an unknown product
     */
    public function setStatus(int $productId, ProductStatus $status): bool
    {
        return $this->transaction($this->db, function () use ($productId, $status): bool {
            $row = $this->db->table('products')->select('status, deleted_at')->where('id', $productId)->get()->getRowArray();

            if ($row === null) {
                throw CatalogValidationException::withErrors(['product' => lang('Catalog.admin.productTools.notFound')]);
            }

            $archive  = $status === ProductStatus::Archived;
            $archived = $row['deleted_at'] !== null;

            if ($row['status'] === $status->value && $archive === $archived) {
                return false;
            }

            if ($archived && ! $archive) {
                $this->products->builder()->where('id', $productId)->update(['deleted_at' => null]);
            }

            $this->products->update($productId, ['status' => $status->value]);

            if ($archive) {
                $this->products->delete($productId);
            }

            return true;
        });
    }

    /**
     * Soft-deletes a variant. The default variant and a product's last variant
     * stay: every product needs one to be bought. Orders keep their own copy
     * of the variant, and carts show a deleted variant as unavailable.
     *
     * @throws CatalogValidationException
     */
    public function deleteVariant(int $variantId): void
    {
        $this->transaction($this->db, function () use ($variantId): void {
            $variant = $this->variants->find($variantId);

            if ($variant === null) {
                throw CatalogValidationException::withErrors(['variant' => lang('Catalog.admin.variants.notFound')]);
            }

            if ((int) $variant->is_default === 1) {
                throw CatalogValidationException::withErrors(['variant' => lang('Catalog.admin.variants.cannotDeleteDefault')]);
            }

            if ($this->variants->where('product_id', $variant->product_id)->countAllResults() <= 1) {
                throw CatalogValidationException::withErrors(['variant' => lang('Catalog.admin.variants.cannotDeleteLast')]);
            }

            $this->variants->delete($variantId);
        });
    }

    /**
     * The "recommended" order of a category, as dragged in the admin: the
     * given products in this order, numbered from 0. Products of the
     * category left out keep their place after them.
     *
     * @param list<int> $productIds
     */
    public function orderInCategory(int $categoryId, array $productIds): void
    {
        $this->transaction($this->db, function () use ($categoryId, $productIds): void {
            $productIds = array_values(array_unique($productIds));
            $others     = $this->db->table('product_categories')
                ->select('product_id')
                ->where('category_id', $categoryId)
                ->whereNotIn('product_id', $productIds === [] ? [0] : $productIds)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('product_id', 'DESC')
                ->get()
                ->getResultArray();

            $order = [...$productIds, ...array_map(static fn (array $row): int => (int) $row['product_id'], $others)];

            foreach ($order as $sortOrder => $productId) {
                $this->db->table('product_categories')
                    ->where('category_id', $categoryId)
                    ->where('product_id', $productId)
                    ->update(['sort_order' => $sortOrder]);
            }
        });
        // No reindex: the order is read from the database, not the search index
    }

    /**
     * Puts products into a category (a bulk action). A product already in
     * it stays where it is; for the others it comes after their current
     * categories, so their main category does not change.
     *
     * @param list<int> $productIds
     */
    public function addToCategory(array $productIds, int $categoryId): void
    {
        $this->transaction($this->db, function () use ($productIds, $categoryId): void {
            foreach ($productIds as $productId) {
                $current = $this->db->table('product_categories')->where('product_id', $productId)->get()->getResultArray();

                if (in_array($categoryId, array_map(static fn (array $row): int => (int) $row['category_id'], $current), true)) {
                    continue;
                }

                $last = max([-1, ...array_map(static fn (array $row): int => (int) $row['position'], $current)]);
                $this->db->table('product_categories')->insert([
                    'product_id'  => $productId,
                    'category_id' => $categoryId,
                    'position'    => $last + 1,
                    'sort_order'  => $this->nextSortOrder($categoryId),
                ]);
            }
        });

        foreach ($productIds as $productId) {
            Events::trigger('catalog.productChanged', $productId);
        }
    }

    /**
     * Takes products out of a category (a bulk action). Where it was their
     * main category, the next one of theirs becomes the main one.
     *
     * @param list<int> $productIds
     */
    public function removeFromCategory(array $productIds, int $categoryId): void
    {
        if ($productIds === []) {
            return;
        }

        $this->db->table('product_categories')->whereIn('product_id', $productIds)->where('category_id', $categoryId)->delete();

        foreach ($productIds as $productId) {
            Events::trigger('catalog.productChanged', $productId);
        }
    }

    /**
     * Replaces the categories a product is in. The first one is its main
     * category (position 0), which gives it its breadcrumbs in the shop;
     * the others follow in the given order.
     *
     * @param list<int> $categoryIds
     */
    public function setCategories(int $productId, array $categoryIds): void
    {
        $this->transaction($this->db, function () use ($productId, $categoryIds): void {
            // Where the product stands in each category it stays in
            $kept = [];

            foreach ($this->db->table('product_categories')->where('product_id', $productId)->get()->getResultArray() as $row) {
                $kept[(int) $row['category_id']] = (int) $row['sort_order'];
            }

            $this->db->table('product_categories')->where('product_id', $productId)->delete();

            $rows = [];

            foreach (array_values(array_unique($categoryIds)) as $position => $categoryId) {
                $rows[] = [
                    'product_id'  => $productId,
                    'category_id' => $categoryId,
                    'position'    => $position,
                    'sort_order'  => $kept[$categoryId] ?? $this->nextSortOrder($categoryId),
                ];
            }

            if ($rows !== []) {
                $this->db->table('product_categories')->insertBatch($rows);
            }
        });

        // A query builder write: the models cannot see it.
        Events::trigger('catalog.productChanged', $productId);
    }

    /**
     * Whether a product is made to the customer's specification, so the
     * right of withdrawal does not apply to it. Archived products and
     * unknown ids are answered too (false for an unknown id), so an old
     * order can still be checked.
     */
    public function isMadeToMeasure(int $productId): bool
    {
        $row = $this->db->table('products')
            ->select('is_made_to_measure')
            ->where('id', $productId)
            ->get()
            ->getRowArray();

        return $row !== null && (int) $row['is_made_to_measure'] === 1;
    }

    /**
     * isMadeToMeasure() for the product of a variant, deleted variants
     * included.
     */
    public function isVariantMadeToMeasure(int $variantId): bool
    {
        $row = $this->db->table('product_variants v')
            ->select('p.is_made_to_measure')
            ->join('products p', 'p.id = v.product_id')
            ->where('v.id', $variantId)
            ->get()
            ->getRowArray();

        return $row !== null && (int) $row['is_made_to_measure'] === 1;
    }

    /**
     * Inserts the variant at zero stock, then sets its starting stock
     * through StockService, so even that is a recorded movement.
     *
     * @param array<string, mixed> $variant
     */
    private function insertVariant(int $productId, array $variant, StockReason $stockReason, ?int $userId): int
    {
        $stock = $variant['stock_on_hand'] ?? 0;
        $stock = $stock === '' ? 0 : filter_var($stock, FILTER_VALIDATE_INT);
        unset($variant['stock_on_hand']);

        if ($stock === false) {
            throw CatalogValidationException::withErrors(['stock_on_hand' => lang('Validation.integer', ['field' => lang('Catalog.fields.stock_on_hand')])]);
        }

        $variantId = $this->variants->insert(array_merge($variant, ['product_id' => $productId]));

        if ($variantId === false) {
            throw CatalogValidationException::withErrors($this->variants->errors());
        }

        if ($stock !== 0) {
            (new StockService($this->db))->set((int) $variantId, $stock, $stockReason, null, null, $userId);
        }

        return (int) $variantId;
    }

    /**
     * A free SKU made from a product name, for a product created without
     * one: "Pletená čiapka" → PLETENA-CIAPKA, then PLETENA-CIAPKA-2, …
     */
    public function skuFor(string $name): string
    {
        $base = strtoupper(Slugger::slugify($name, 56));
        $base = $base === '' ? 'PRODUCT' : $base;
        $sku  = $base;

        for ($number = 2; $this->db->table('product_variants')->where('sku', $sku)->countAllResults() > 0; $number++) {
            $sku = $base . '-' . $number;
        }

        return $sku;
    }

    /**
     * After the last product of a category: a product added to a category
     * goes to the end of its recommended order.
     */
    private function nextSortOrder(int $categoryId): int
    {
        $row = $this->db->table('product_categories')
            ->selectMax('sort_order', 'last')
            ->where('category_id', $categoryId)
            ->get()
            ->getRowArray();

        return $row === null || $row['last'] === null ? 0 : (int) $row['last'] + 1;
    }
}
