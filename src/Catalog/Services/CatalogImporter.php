<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\Catalog;
use IgniterShop\Catalog\Config\Stock;
use IgniterShop\Catalog\Contracts\CatalogSectionInterface;
use IgniterShop\Catalog\Entities\ProductImage;
use IgniterShop\Catalog\Enums\Availability;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\Gtin;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Libraries\ProductDocuments;
use IgniterShop\Catalog\Libraries\Specs;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Media\Entities\Media;
use IgniterShop\Media\Exceptions\MediaException;
use IgniterShop\Media\Libraries\FileName;
use IgniterShop\Media\Services\MediaService;
use IgniterShop\Tax\Libraries\VatCalculator;
use IgniterShop\Tax\Services\TaxService;
use InvalidArgumentException;

/**
 * Brings a catalog in from a plain structure (decoded JSON), e.g. a
 * supplier's price list or another shop's export. It can run again: a
 * category is matched by its name under the same parent, a product by the
 * SKU of its default variant, and what matches is updated, not repeated.
 *
 *     {
 *       "categories": [
 *         {"key": "business", "name": {"sk": "Pre firmy"}, "business": true, "position": 1},
 *         {"key": "pens", "parent": "business", "name": {"sk": "Perá"}, "description": {"sk": "…"}}
 *       ],
 *       "options": [
 *         {"code": "colour", "name": {"sk": "Farba", "en": "Colour"},
 *          "values": [{"code": "green", "name": {"sk": "Zelená", "en": "Green"}}]}
 *       ],
 *       "products": [
 *         {"sku": "AP800191", "status": "active", "tax_class": "standard",
 *          "name": {"sk": "Rozoros guľôčkové pero"}, "short_description": {"sk": "…"}, "description": {"sk": "…"},
 *          "specs": {"sk": [["Materiál", "hliník"], ["Rozmer", "ø10×137 mm"]]},
 *          "price_net": "0,78", "stock": null, "weight_g": 12, "gtin": "5996425916680",
 *          "availability": "made_to_order", "lead_time_days": 10,
 *          "categories": ["pens"], "images": ["rozoros.jpg"],
 *          "documents": [{"file": "rozoros-manual.pdf", "title": {"sk": "Návod"}, "public": true}],
 *          "variants": [
 *            {"sku": "AP800191-07", "gtin": "5996425916680", "options": {"colour": "green"}, "images": ["AP800191-07.jpg"]}
 *          ]}
 *       ],
 *       "settings": {
 *         "Shop": {"name": "Demo Shop", "logo": "media/brand/logo.svg"},
 *         "Home": {"heroTitle": "…", "heroImage1": "media/site/hero.jpg"},
 *         "Languages": {"enabled": ["en"]},
 *         "files": ["media/brand/logo.svg", "media/site/hero.jpg"]
 *       },
 *       "pages": [
 *         {"code": "terms", "published": true, "footer": true, "position": 1,
 *          "title": {"sk": "Obchodné podmienky"}, "slug": {"sk": "obchodne-podmienky"}, "body": {"sk": "…"}}
 *       ]
 *     }
 *
 * - settings, pages and any other key: a section registered in
 *   Config\Catalog::$sections (see CatalogSectionInterface), run after the
 *   products unless $withSections is false; a key no section knows is
 *   ignored. "settings" (Services\SettingsSection) takes only the settings
 *   listed in Config\Catalog::$settings and the pictures in "files", read
 *   from public/ in the import directory;
 * - price: "price" is with VAT, "price_net" without it (computed with the
 *   tax class rate in force today); one of them is required;
 * - stock: a number tracks stock, null or missing does not; a new
 *   variant's stock is a movement recorded as StockReason::Import, and an
 *   update leaves the stock alone;
 * - availability: "in_stock" (default) or "made_to_order", with
 *   lead_time_days (working days); a variant takes the product's unless it
 *   has its own;
 * - images: files relative to the given base directory, added only to a
 *   product without images (an update never repeats them); a variant's
 *   images belong to that variant, the first variant's lead;
 * - documents: files relative to the same directory, stored by the Media
 *   domain; each is added once (a product that already has a document of
 *   that file name keeps it), public unless "public" is false;
 * - variants: optional; without them the product has one variant with the
 *   product's SKU. A variant takes the product's price, stock and weight
 *   unless it has its own; "options" picks option values by code;
 * - options: created when missing (matched by code), names filled in;
 * - specs: "Name: value" lines, or a list of [name, value] pairs;
 * - gtin: an EAN with a valid check digit, otherwise left out with a note;
 * - images: a file name, or {"file": "…", "kind": "photo|render|ai", "alt": "…"};
 * - made_to_measure: the product's flag, changed only when given;
 * - extensions: the data of the product extensions by their key
 *   (Config\Catalog::$productExtensions), e.g. {"gift_wrap": {"wrappable": true}};
 *   each extension takes its own, an unknown key is logged and skipped;
 * - tiers: a variant's quantity prices, [{"min": 10, "price": "2,50"}], replaced
 *   when given;
 * - slug, badge, meta_title, meta_description: per locale, like the name;
 * - a category may have "active": false, an "image" (a file in the same
 *   directory, set when the category has none) and a slug and meta texts.
 *
 * CatalogExporter writes this format, so a shop, with its settings,
 * content and pages, can be moved or restored with catalog:export and
 * catalog:import.
 *
 * @internal
 */
final class CatalogImporter
{
    /**
     * The catalog's own keys; a section cannot take them.
     *
     * @var list<string>
     */
    public const array KEYS = ['categories', 'options', 'products'];

    /**
     * The keys of a category the importer reads; any other is logged.
     *
     * @var list<string>
     */
    private const array CATEGORY_KEYS = ['key', 'parent', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'business', 'active', 'image', 'position'];

    /**
     * The keys of a product the importer reads; any other is logged.
     *
     * @var list<string>
     */
    private const array PRODUCT_KEYS = [
        'sku', 'status', 'tax_class', 'name', 'badge', 'slug', 'short_description', 'description', 'specs', 'care_instructions',
        'safety_info', 'meta_title', 'meta_description', 'categories', 'images', 'documents', 'made_to_measure', 'extensions',
        'variants', 'price', 'price_net', 'stock', 'weight_g', 'gtin', 'availability', 'lead_time_days',
    ];

    /**
     * The keys of a variant the importer reads; any other is logged.
     *
     * @var list<string>
     */
    private const array VARIANT_KEYS = ['sku', 'gtin', 'price', 'price_net', 'stock', 'weight_g', 'availability', 'lead_time_days', 'options', 'tiers', 'images'];

    /**
     * @var list<string> what happened, line by line
     */
    public array $log = [];

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @param list<CatalogSectionInterface>|null $sections the shop's settings, pages, …; default Config\Catalog::$sections
     */
    public function __construct(
        private readonly CategoryService $categories = new CategoryService(),
        private readonly ProductService $products = new ProductService(),
        private readonly ProductImageService $images = new ProductImageService(),
        private readonly TaxService $tax = new TaxService(),
        private readonly MediaService $media = new MediaService(),
        private readonly ?array $sections = null,
    ) {
        $this->db = Database::connect();
    }

    /**
     * @param array<string, mixed> $catalog
     * @param bool                 $withSections also the registered sections (settings, pages, …) the file has
     *
     * @return array{categories: int, created: int, updated: int, images: int, documents: int, failed: int}
     */
    public function import(array $catalog, string $imageDirectory = '', bool $replaceImages = false, bool $withSections = true): array
    {
        $stats   = ['categories' => 0, 'created' => 0, 'updated' => 0, 'images' => 0, 'documents' => 0, 'failed' => 0];
        $keys    = [];
        $options = $this->options((array) ($catalog['options'] ?? []));

        foreach ((array) ($catalog['categories'] ?? []) as $category) {
            if (! is_array($category)) {
                continue;
            }

            $key    = (string) ($category['key'] ?? '');
            $parent = isset($category['parent']) ? ($keys[(string) $category['parent']] ?? null) : null;
            // Only an explicit "position" is applied to a category that exists; a new one without it goes to the end of its level
            $position   = isset($category['position']) && is_numeric($category['position']) ? (int) $category['position'] : null;
            $keys[$key] = $this->category($category, $parent, $imageDirectory, $position);
            $stats['categories']++;
        }

        foreach ((array) ($catalog['products'] ?? []) as $index => $product) {
            if (! is_array($product)) {
                continue;
            }

            try {
                $result = $this->product($product, $keys, $options, $imageDirectory, $replaceImages);
                $stats[$result['created'] ? 'created' : 'updated']++;
                $stats['images'] += $result['images'];
                $stats['documents'] += $result['documents'];
            } catch (CatalogValidationException|InvalidArgumentException $e) {
                $stats['failed']++;
                $errors      = $e instanceof CatalogValidationException ? implode(' ', $e->getErrors()) : $e->getMessage();
                $this->log[] = sprintf('#%d %s: %s', $index + 1, (string) ($product['sku'] ?? '?'), $errors);
            }
        }

        if ($withSections) {
            $this->sections($catalog, $imageDirectory);
        }

        return $stats;
    }

    /**
     * The real path of a file inside the directory, or null for a missing
     * file or one outside it ("../", a link elsewhere).
     */
    public static function fileInside(string $directory, string $file): ?string
    {
        if ($file === '') {
            return null;
        }

        $root = realpath($directory === '' ? '.' : $directory);
        $real = realpath(rtrim($directory, '/') . '/' . ltrim($file, '/'));

        if ($root === false || $real === false || ! is_file($real) || ! str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    /**
     * Every registered section whose key the file has, after the products.
     * The catalog's own keys and unknown ones are left alone.
     *
     * @param array<string, mixed> $catalog
     */
    private function sections(array $catalog, string $directory): void
    {
        foreach ($this->sections ?? config(Catalog::class)->sectionInstances() as $section) {
            $key = $section->key();

            if (in_array($key, self::KEYS, true) || ! array_key_exists($key, $catalog)) {
                continue;
            }

            if (! is_array($catalog[$key])) {
                $this->log[] = $key . ': not a section, skipped';

                continue;
            }

            foreach ($section->import($catalog[$key], $directory) as $line) {
                $this->log[] = $line;
            }
        }
    }

    /**
     * @param array<string, mixed> $category
     */
    private function category(array $category, ?int $parentId, string $directory = '', ?int $position = null): int
    {
        $this->reportUnknownKeys($category, self::CATEGORY_KEYS, 'category ' . ($category['key'] ?? '?'));

        $translations = $this->translations($category, ['name', 'slug', 'description', 'meta_title', 'meta_description']);
        $default      = config('App')->defaultLocale;
        $name         = (string) ($translations[$default]['name'] ?? '');

        if ($name === '') {
            throw new InvalidArgumentException('A category needs a name in the default locale.');
        }

        $existing = $this->db->table('categories c')
            ->select('c.id')
            ->join('category_translations t', 't.category_id = c.id')
            ->where('t.locale', $default)
            ->where('t.name', $name)
            ->where('c.parent_id', $parentId)
            ->get()
            ->getRowArray();

        $categoryId = $existing !== null
            ? (int) $existing['id']
            : $this->categories->create([
                'parent_id'   => $parentId,
                'position'    => $position,
                'is_business' => ($category['business'] ?? false) === true ? 1 : 0,
                'is_active'   => ($category['active'] ?? true) === false ? 0 : 1,
            ], $translations);

        if ($existing !== null && $position !== null) {
            $this->categories->move($categoryId, $parentId, $position);
        }

        $this->categoryImage($categoryId, $category['image'] ?? null, $directory);

        return $categoryId;
    }

    /**
     * The category's image from the import directory, for a category that
     * has none yet.
     */
    private function categoryImage(int $categoryId, mixed $file, string $directory): void
    {
        if (! is_string($file) || $file === '') {
            return;
        }

        $current = $this->db->table('categories')->select('image_path')->where('id', $categoryId)->get()->getRow('image_path');

        if ($current !== null && $current !== '') {
            return;
        }

        $real = self::fileInside($directory, $file);

        if ($real === null) {
            $this->log[] = 'Image not found: ' . $file;

            return;
        }

        try {
            $this->categories->setImage($categoryId, $real);
        } catch (CatalogValidationException $e) {
            $this->log[] = $file . ': ' . implode(' ', $e->getErrors());
        }
    }

    /**
     * Options and their values by code, created when missing.
     *
     * @param list<mixed> $options
     *
     * @return array<string, array{id: int, values: array<string, int>}>
     */
    private function options(array $options): array
    {
        $service = new OptionService();
        $known   = [];

        foreach ($options as $option) {
            if (! is_array($option) || ! is_string($option['code'] ?? null) || $option['code'] === '') {
                continue;
            }

            $code     = $option['code'];
            $optionId = $this->db->table('options')->select('id')->where('code', $code)->get()->getRow('id');
            $optionId = $optionId === null ? $service->createOption(['code' => $code], $this->names($option)) : (int) $optionId;

            $known[$code] = ['id' => $optionId, 'values' => []];

            foreach ((array) ($option['values'] ?? []) as $position => $value) {
                if (! is_array($value) || ! is_string($value['code'] ?? null) || $value['code'] === '') {
                    continue;
                }

                $valueId = $this->db->table('option_values')->select('id')->where('option_id', $optionId)->where('code', $value['code'])->get()->getRow('id');

                $known[$code]['values'][$value['code']] = $valueId === null
                    ? $service->createValue($optionId, array_filter(['code' => $value['code'], 'position' => (int) $position, 'swatch' => is_string($value['swatch'] ?? null) ? $value['swatch'] : null], static fn ($field): bool => $field !== null), $this->names($value))
                    : (int) $valueId;
            }
        }

        return $known;
    }

    /**
     * @param array<string, mixed>                                      $product
     * @param array<string, int>                                        $categoryKeys
     * @param array<string, array{id: int, values: array<string, int>}> $options
     *
     * @return array{created: bool, images: int, documents: int}
     */
    private function product(array $product, array $categoryKeys, array $options, string $imageDirectory, bool $replaceImages): array
    {
        $sku = trim((string) ($product['sku'] ?? ''));

        if ($sku === '') {
            throw new InvalidArgumentException('A product needs a SKU.');
        }

        $this->reportUnknownKeys($product, self::PRODUCT_KEYS, $sku);

        $taxClassId   = (int) $this->tax->inForce((string) ($product['tax_class'] ?? 'standard'))->id;
        $translations = $this->translations($product, ['name', 'badge', 'slug', 'short_description', 'description', 'specs', 'care_instructions', 'safety_info', 'meta_title', 'meta_description']);
        $variants     = [];

        foreach ((array) ($product['variants'] ?? [['sku' => $sku]]) as $variant) {
            if (is_array($variant)) {
                $variants[] = $this->variant($variant + ['sku' => $sku], $product, $taxClassId);
            }
        }

        if ($variants === []) {
            throw new InvalidArgumentException('A product needs a variant.');
        }

        $skus      = array_values(array_unique([$sku, ...array_column(array_column($variants, 'row'), 'sku')]));
        $existing  = $this->db->table('product_variants')->select('product_id')->whereIn('sku', $skus)->where('deleted_at')->get()->getRowArray();
        $isCreated = $existing === null;

        if ($isCreated) {
            $productId = $this->products->create(
                ['tax_class_id' => $taxClassId, 'status' => (string) ($product['status'] ?? 'draft')],
                $translations,
                $variants[0]['row'],
                StockReason::Import,
            );
        } else {
            $productId = (int) $existing['product_id'];

            foreach ($translations as $locale => $fields) {
                $this->products->saveTranslation($productId, $locale, $fields);
            }

            $this->adoptSimpleVariant($productId, $sku, $variants[0]['row']['sku']);
        }

        $this->flags($productId, $product);

        $variantIds = [];

        foreach ($variants as $variant) {
            $row = $this->db->table('product_variants')->select('id, price_gross')->where('product_id', $productId)->where('sku', $variant['row']['sku'])->where('deleted_at')->get()->getRowArray();

            if ($row === null) {
                $variantId = $this->products->addVariant($productId, $variant['row'], StockReason::Import);
            } else {
                $variantId = (int) $row['id'];

                if ($variant['row']['price_gross'] !== (int) $row['price_gross']) {
                    $this->products->changePrice($variantId, $variant['row']['price_gross']);
                }

                $variants = model(ProductVariantModel::class, false);

                $fields = [
                    'gtin'           => $variant['row']['gtin'],
                    'weight_g'       => $variant['row']['weight_g'],
                    'availability'   => $variant['row']['availability'],
                    'lead_time_days' => $variant['row']['lead_time_days'],
                ];

                if (! $variants->update($variantId, $fields)) {
                    throw CatalogValidationException::withErrors($variants->errors());
                }
            }

            $chosen = [];

            foreach ($variant['options'] as $optionCode => $valueCode) {
                if (! isset($options[$optionCode]['values'][$valueCode])) {
                    throw new InvalidArgumentException(sprintf('Unknown option value %s: %s.', $optionCode, $valueCode));
                }

                $chosen[$options[$optionCode]['id']] = $options[$optionCode]['values'][$valueCode];
            }

            if ($chosen !== []) {
                $this->products->setOptionValues($variantId, $chosen);
            }

            if ($variant['tiers'] !== null) {
                (new PriceTiers())->save($variantId, $variant['tiers']);
            }

            $variantIds[] = ['id' => $variantId, 'images' => $variant['images']];
        }

        $categoryIds = array_values(array_filter(array_map(
            static fn ($key): ?int => $categoryKeys[(string) $key] ?? null,
            (array) ($product['categories'] ?? []),
        )));

        if ($categoryIds !== []) {
            $this->products->setCategories($productId, $categoryIds);
        }

        return [
            'created'   => $isCreated,
            'images'    => $this->images($productId, (array) ($product['images'] ?? []), $variantIds, $imageDirectory, $replaceImages),
            'documents' => $this->documents($productId, (array) ($product['documents'] ?? []), $imageDirectory),
        ];
    }

    /**
     * A product imported before without variants has one variant with the
     * product's SKU. When it now comes with variants that do not include
     * that SKU, the old variant becomes the first of them (it keeps its
     * price history and order lines).
     */
    private function adoptSimpleVariant(int $productId, string $productSku, string $firstSku): void
    {
        if ($productSku === $firstSku) {
            return;
        }

        $variants = $this->db->table('product_variants')->select('id, sku')->where('product_id', $productId)->where('deleted_at')->get()->getResultArray();
        $skus     = array_column($variants, 'sku', 'id');

        if (in_array($firstSku, $skus, true) || ! in_array($productSku, $skus, true)) {
            return;
        }

        $model = model(ProductVariantModel::class, false);

        if (! $model->update((int) array_search($productSku, $skus, true), ['sku' => $firstSku])) {
            throw CatalogValidationException::withErrors($model->errors());
        }

        $this->log[] = sprintf('%s: variant renamed to %s', $productSku, $firstSku);
    }

    /**
     * One variant's row (with what it inherits from the product), its
     * option codes and its images.
     *
     * @param array<string, mixed> $variant
     * @param array<string, mixed> $product
     *
     * @return array{row: array{sku: string, gtin: string|null, price_gross: int, track_stock: int, stock_on_hand: int, weight_g: int|null, availability: string, lead_time_days: int|null}, options: array<string, string>, images: list<mixed>, tiers: list<array{min: int, price: int}>|null}
     */
    private function variant(array $variant, array $product, int $taxClassId): array
    {
        $this->reportUnknownKeys($variant, self::VARIANT_KEYS, 'variant ' . $variant['sku']);

        $availability = (string) ($variant['availability'] ?? $product['availability'] ?? Availability::InStock->value);
        $leadTime     = array_key_exists('lead_time_days', $variant) ? $variant['lead_time_days'] : ($product['lead_time_days'] ?? null);

        if (Availability::tryFrom($availability) === null) {
            throw new InvalidArgumentException('Unknown availability ' . $availability . '.');
        }

        if ($leadTime !== null && (! is_int($leadTime) || $leadTime < 1 || $leadTime > config(Stock::class)->maxLeadTimeDays)) {
            throw new InvalidArgumentException('lead_time_days must be a whole number of working days.');
        }

        $sku    = trim((string) $variant['sku']);
        $stock  = array_key_exists('stock', $variant) ? $variant['stock'] : ($product['stock'] ?? null);
        $gtin   = trim((string) ($variant['gtin'] ?? (isset($product['variants']) ? '' : ($product['gtin'] ?? ''))));
        $price  = isset($variant['price']) || isset($variant['price_net']) ? $variant : $product;
        $weight = $variant['weight_g'] ?? $product['weight_g'] ?? null;

        if ($gtin !== '' && ! Gtin::isValid($gtin)) {
            $this->log[] = $sku . ': invalid GTIN ' . $gtin . ', left out';
            $gtin        = '';
        }

        $options = [];

        foreach ((array) ($variant['options'] ?? []) as $optionCode => $valueCode) {
            $options[(string) $optionCode] = (string) $valueCode;
        }

        $tiers = null;

        if (isset($variant['tiers']) && is_array($variant['tiers'])) {
            $tiers = [];

            foreach ($variant['tiers'] as $tier) {
                if (! is_array($tier) || ! isset($tier['min'], $tier['price'])) {
                    throw new InvalidArgumentException('A tier needs "min" and "price".');
                }

                $tiers[] = ['min' => (int) $tier['min'], 'price' => Money::toCents((string) $tier['price'])];
            }
        }

        return [
            'row' => [
                'sku'            => $sku,
                'gtin'           => $gtin === '' ? null : $gtin,
                'price_gross'    => $this->priceGross($price, $taxClassId),
                'track_stock'    => is_int($stock) ? 1 : 0,
                'stock_on_hand'  => is_int($stock) ? $stock : 0,
                'weight_g'       => $weight === null ? null : (int) $weight,
                'availability'   => $availability,
                'lead_time_days' => $leadTime,
            ],
            'options' => $options,
            'images'  => array_values((array) ($variant['images'] ?? [])),
            'tiers'   => $tiers,
        ];
    }

    /**
     * The product's made-to-measure flag, when the file gives it (a missing
     * one leaves the stored value alone), and what the product extensions
     * take from `extensions`.
     *
     * @param array<string, mixed> $product
     */
    private function flags(int $productId, array $product): void
    {
        $row = [];

        if (array_key_exists('made_to_measure', $product)) {
            $row['is_made_to_measure'] = $product['made_to_measure'] === true ? 1 : 0;
        }

        if ($row !== [] && ! model(ProductModel::class, false)->update($productId, $row)) {
            throw CatalogValidationException::withErrors(model(ProductModel::class, false)->errors());
        }

        if (is_array($product['extensions'] ?? null)) {
            foreach (service('productExtensions')->import($productId, $product['extensions']) as $line) {
                $this->log[] = sprintf('%s: %s', (string) ($product['sku'] ?? '?'), $line);
            }
        }
    }

    /**
     * Images for a product that has none yet (or all new ones with
     * $replace): the product's own, then each variant's (tied to it).
     *
     * @param list<mixed>                               $files
     * @param list<array{id: int, images: list<mixed>}> $variants
     */
    private function images(int $productId, array $files, array $variants, string $directory, bool $replace): int
    {
        $queue = array_map(static fn ($file): array => ['file' => $file, 'variant' => null], $files);

        foreach ($variants as $variant) {
            foreach ($variant['images'] as $file) {
                $queue[] = ['file' => $file, 'variant' => $variant['id']];
            }
        }

        $existing = array_map(intval(...), array_column($this->db->table('product_images')->select('id')->where('product_id', $productId)->get()->getResultArray(), 'id'));

        if ($existing !== [] && (! $replace || $queue === [])) {
            return 0;
        }

        $added = 0;

        foreach ($queue as $item) {
            $entry = is_array($item['file']) ? $item['file'] : ['file' => $item['file']];
            $file  = is_string($entry['file'] ?? null) ? $entry['file'] : '';
            $real  = self::fileInside($directory, $file);

            if ($real === null) {
                $this->log[] = 'Image not found: ' . $file;

                continue;
            }

            try {
                $image = $this->images->upload($productId, $real, $item['variant'], is_string($entry['alt'] ?? null) ? $entry['alt'] : null);

                if (is_string($entry['kind'] ?? null) && $entry['kind'] !== ProductImage::PHOTO) {
                    $this->images->update($productId, [(int) $image->id => ['kind' => $entry['kind']]]);
                }

                $added++;
            } catch (CatalogValidationException $e) {
                $this->log[] = $file . ': ' . implode(' ', $e->getErrors());
            }
        }

        // The old ones go only once the new ones are in
        if ($added > 0) {
            foreach ($existing as $imageId) {
                $this->images->delete($productId, $imageId);
            }
        }

        return $added;
    }

    /**
     * Documents of the product, each added once: a file whose name the
     * product already has a document of is skipped.
     *
     * @param list<mixed> $documents {"file": "…", "title": {"sk": "…"}, "public": true}, or just the file
     */
    private function documents(int $productId, array $documents, string $directory): int
    {
        $existing = array_map(static fn (Media $media): string => $media->original_name, $this->media->listOf(ProductDocuments::SOURCE, $productId));
        $added    = 0;

        foreach ($documents as $document) {
            $document = is_array($document) ? $document : ['file' => $document];
            $file     = is_string($document['file'] ?? null) ? $document['file'] : '';
            $real     = self::fileInside($directory, $file);

            if ($real === null) {
                $this->log[] = 'Document not found: ' . $file;

                continue;
            }

            $name = FileName::clean(basename($file));

            if (in_array($name, $existing, true)) {
                continue;
            }

            try {
                $this->media->upload(ProductDocuments::SOURCE, $productId, $real, [
                    'name'   => $name,
                    'title'  => $this->localized($document['title'] ?? null),
                    'public' => ($document['public'] ?? true) !== false,
                ]);
                $existing[] = $name;
                $added++;
            } catch (MediaException $e) {
                $this->log[] = $file . ': ' . implode(' ', $e->getErrors());
            }
        }

        return $added;
    }

    /**
     * A text given per locale ({"sk": "…", "en": "…"}) in the shop's
     * default locale, else the first one given; a plain string as it is.
     */
    private function localized(mixed $value): ?string
    {
        if (is_string($value)) {
            return trim($value) === '' ? null : trim($value);
        }

        if (! is_array($value)) {
            return null;
        }

        $default = config('App')->defaultLocale;
        $texts   = array_filter($value, static fn ($text): bool => is_string($text) && trim($text) !== '');

        if ($texts === []) {
            return null;
        }

        return trim((string) ($texts[$default] ?? reset($texts)));
    }

    /**
     * {"name": {"sk": "…"}} as locale => ['name' => …], supported locales only.
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, array{name: string}>
     */
    private function names(array $item): array
    {
        $names = [];

        foreach ((array) ($item['name'] ?? []) as $locale => $name) {
            if (in_array($locale, config('App')->supportedLocales, true) && is_string($name) && trim($name) !== '') {
                $names[$locale] = ['name' => trim($name)];
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $product
     */
    private function priceGross(array $product, int $taxClassId): int
    {
        if (isset($product['price'])) {
            return Money::toCents((string) $product['price']);
        }

        if (isset($product['price_net'])) {
            return VatCalculator::grossFromNet(Money::toCents((string) $product['price_net']), $this->tax->rateFor($taxClassId));
        }

        throw new InvalidArgumentException('A product needs "price" or "price_net".');
    }

    /**
     * Logs each key of a category, product or variant the importer does not
     * read, so a file in an older or foreign shape does not import
     * "successfully" with parts missing.
     *
     * @param array<array-key, mixed> $item
     * @param list<string>            $known
     */
    private function reportUnknownKeys(array $item, array $known, string $where): void
    {
        foreach (array_keys($item) as $key) {
            $key = (string) $key;

            if (in_array($key, $known, true)) {
                continue;
            }

            $this->log[] = sprintf('%s: unknown key "%s", skipped', $where, $key);
        }
    }

    /**
     * {"name": {"sk": "…", "en": "…"}, …} as locale => field => value, for
     * supported locales only.
     *
     * @param array<string, mixed> $item
     * @param list<string>         $fields
     *
     * @return array<string, array<string, string>>
     */
    private function translations(array $item, array $fields): array
    {
        $translations = [];

        foreach ($fields as $field) {
            foreach ((array) ($item[$field] ?? []) as $locale => $value) {
                if ($field === 'specs' && is_array($value)) {
                    $value = Specs::format(array_values(array_filter($value, is_array(...))));
                }

                if (in_array($locale, config('App')->supportedLocales, true) && is_string($value) && trim($value) !== '') {
                    $translations[$locale][$field] = trim($value);
                }
            }
        }

        return $translations;
    }
}
