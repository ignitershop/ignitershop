<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\I18n\Time;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Libraries\Slugger;
use IgniterShop\Catalog\Models\OptionModel;
use IgniterShop\Catalog\Models\OptionValueModel;
use IgniterShop\Catalog\Models\PriceHistoryModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\CategoryService;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;
use Override;
use RuntimeException;

/**
 * Development-only demo catalog: three categories (one nested), eight
 * products, sizes as variants, and two discounts with a price history
 * behind them so the Omnibus line shows. The texts are written in every
 * language the shop supports: Slovak and English ones exist, any other
 * language gets the English text.
 *
 * Run with `php spark db:seed "IgniterShop\Shop\Database\Seeds\CatalogDemoSeeder"`.
 * Idempotent: a category whose slug in the shop's default language exists,
 * or a product whose first SKU exists, is skipped. Seeds nothing unless dev login is enabled
 * (development on the Dev::$host base URL).
 */
class CatalogDemoSeeder extends Seeder
{
    /**
     * @var array<string, array{parent: string|null, sk: string, en: string}>
     */
    public const array CATEGORIES = [
        'tshirts'     => ['parent' => null, 'sk' => 'Tričká', 'en' => 'T-shirts'],
        'accessories' => ['parent' => null, 'sk' => 'Doplnky', 'en' => 'Accessories'],
        'hats'        => ['parent' => 'accessories', 'sk' => 'Čiapky', 'en' => 'Hats'],
    ];

    /**
     * @var array<string, array{sk: string, en: string}>
     */
    public const array SIZES = [
        's'  => ['sk' => 'S', 'en' => 'S'],
        'm'  => ['sk' => 'M', 'en' => 'M'],
        'l'  => ['sk' => 'L', 'en' => 'L'],
        'xl' => ['sk' => 'XL', 'en' => 'XL'],
    ];

    /**
     * price and discount are gross cents; a discount is the current price,
     * with price kept as the struck-through one.
     *
     * @var list<array{sku: string, category: string, sk: array{0: string, 1: string}, en: array{0: string, 1: string}, price: int, discount?: int, sizes?: list<string>, stock: int, backorder?: bool}>
     */
    public const array PRODUCTS = [
        ['sku' => 'DEMO-TEE-PRINT', 'category' => 'tshirts', 'sk' => ['Tričko Lúka', 'Bavlnené tričko s ručne tlačeným motívom.'], 'en' => ['Lúka T-shirt', 'Cotton T-shirt with a hand-printed design.'], 'price' => 2490, 'sizes' => ['s', 'm', 'l'], 'stock' => 8],
        ['sku' => 'DEMO-TEE-LOGO', 'category' => 'tshirts', 'sk' => ['Tričko s logom', 'Klasické tričko s malým logom na hrudi.'], 'en' => ['Logo T-shirt', 'A classic T-shirt with a small chest logo.'], 'price' => 2290, 'discount' => 1890, 'sizes' => ['s', 'm', 'l', 'xl'], 'stock' => 5],
        ['sku' => 'DEMO-HOODIE', 'category' => 'tshirts', 'sk' => ['Mikina Lúka', 'Teplá mikina s kapucňou.'], 'en' => ['Lúka hoodie', 'A warm hooded sweatshirt.'], 'price' => 4990, 'sizes' => ['m', 'l'], 'stock' => 3],
        ['sku' => 'DEMO-TOTE', 'category' => 'accessories', 'sk' => ['Plátená taška', 'Pevná taška na nákupy aj do školy.'], 'en' => ['Canvas tote bag', 'A sturdy bag for shopping or school.'], 'price' => 1590, 'stock' => 20],
        ['sku' => 'DEMO-MUG', 'category' => 'accessories', 'sk' => ['Hrnček Lúka', 'Keramický hrnček, 300 ml.'], 'en' => ['Lúka mug', 'A ceramic mug, 300 ml.'], 'price' => 1290, 'discount' => 990, 'stock' => 12],
        ['sku' => 'DEMO-STICKERS', 'category' => 'accessories', 'sk' => ['Sada nálepiek', 'Desať vinylových nálepiek.'], 'en' => ['Sticker pack', 'Ten vinyl stickers.'], 'price' => 390, 'stock' => 0, 'backorder' => true],
        ['sku' => 'DEMO-BEANIE', 'category' => 'hats', 'sk' => ['Zimná čiapka', 'Pletená čiapka z merino vlny.'], 'en' => ['Winter beanie', 'A knitted merino wool beanie.'], 'price' => 1990, 'stock' => 6],
        ['sku' => 'DEMO-CAP', 'category' => 'hats', 'sk' => ['Šiltovka', 'Bavlnená šiltovka s výšivkou.'], 'en' => ['Baseball cap', 'A cotton cap with embroidery.'], 'price' => 1790, 'stock' => 0],
    ];

    #[Override]
    public function run(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->call(TaxClassSeeder::class);

        $taxClassId = (int) ($this->db->table('tax_classes')->select('id')->where('code', 'standard')->get()->getRowArray()['id'] ?? 0);

        if ($taxClassId === 0) {
            throw new RuntimeException('The standard tax class is missing.');
        }

        $categoryIds = $this->seedCategories();
        $sizeIds     = $this->seedSizes();

        foreach (self::PRODUCTS as $product) {
            $this->seedProduct($product, $taxClassId, $categoryIds[$product['category']], $sizeIds);
        }
    }

    /**
     * Demo data belongs on a developer's machine only.
     */
    protected function enabled(): bool
    {
        return dev_login_enabled();
    }

    /**
     * @return array<string, int> key => category id
     */
    private function seedCategories(): array
    {
        $service  = new CategoryService();
        $ids      = [];
        $position = 0;

        foreach (self::CATEGORIES as $key => $category) {
            $names    = $this->localized(['sk' => $category['sk'], 'en' => $category['en']]);
            $default  = ShopLocales::default();
            $existing = $this->db->table('category_translations')->select('category_id')
                ->where('locale', $default)->where('slug', Slugger::slugify($names[$default]))->get()->getRowArray();

            if ($existing !== null) {
                $ids[$key] = (int) $existing['category_id'];

                continue;
            }

            $ids[$key] = $service->create(
                ['parent_id' => $category['parent'] === null ? null : $ids[$category['parent']], 'position' => $position++],
                array_map(static fn (string $name): array => ['name' => $name], $names),
            );
        }

        return $ids;
    }

    /**
     * @return array<string, int> size code => option value id
     */
    private function seedSizes(): array
    {
        $options = model(OptionModel::class, false);
        $option  = $this->db->table('options')->select('id')->where('code', 'size')->get()->getRowArray();

        if ($option === null) {
            $optionId = (int) $options->insert([
                'code'         => 'size',
                'position'     => 0,
                'translations' => $this->localized(['sk' => ['name' => 'Veľkosť'], 'en' => ['name' => 'Size']]),
            ]);
        } else {
            $optionId = (int) $option['id'];
        }

        $values   = model(OptionValueModel::class, false);
        $ids      = [];
        $position = 0;

        foreach (self::SIZES as $code => $names) {
            $value = $this->db->table('option_values')->select('id')
                ->where('option_id', $optionId)->where('code', $code)->get()->getRowArray();

            $ids[$code] = $value !== null ? (int) $value['id'] : (int) $values->insert([
                'option_id'    => $optionId,
                'code'         => $code,
                'position'     => $position,
                'translations' => array_map(static fn (string $name): array => ['name' => $name], $this->localized($names)),
            ]);
            $position++;
        }

        return $ids;
    }

    /**
     * @param array{sku: string, category: string, sk: array{0: string, 1: string}, en: array{0: string, 1: string}, price: int, discount?: int, sizes?: list<string>, stock: int, backorder?: bool} $product
     * @param array<string, int>                                                                                                                                                                     $sizeIds
     */
    private function seedProduct(array $product, int $taxClassId, int $categoryId, array $sizeIds): void
    {
        $sizes = $product['sizes'] ?? [];
        $skus  = $sizes === [] ? [$product['sku']] : array_map(static fn (string $size): string => $product['sku'] . '-' . strtoupper($size), $sizes);

        if ($this->db->table('product_variants')->where('sku', $skus[0])->countAllResults() > 0) {
            return;
        }

        $service = new ProductService();
        $variant = static fn (string $sku, int $position): array => [
            'sku'             => $sku,
            'price_gross'     => $product['price'],
            'stock_on_hand'   => $product['stock'],
            'track_stock'     => 1,
            'allow_backorder' => (int) ($product['backorder'] ?? false),
            'position'        => $position,
        ];

        $productId = $service->create(
            ['tax_class_id' => $taxClassId, 'status' => ProductStatus::Active->value],
            array_map(
                static fn (array $text): array => ['name' => $text[0], 'short_description' => $text[1], 'description' => $text[1]],
                $this->localized(['sk' => $product['sk'], 'en' => $product['en']]),
            ),
            $variant($skus[0], 0),
        );

        $variantIds = [(int) model(ProductVariantModel::class, false)->defaultFor($productId)?->id];

        foreach (array_slice($skus, 1) as $index => $sku) {
            $variantIds[] = $service->addVariant($productId, $variant($sku, $index + 1));
        }

        foreach ($sizes as $index => $size) {
            $this->db->table('variant_option_values')->insert(['variant_id' => $variantIds[$index], 'option_value_id' => $sizeIds[$size]]);
        }

        $service->setCategories($productId, [$categoryId]);

        if (isset($product['discount'])) {
            foreach ($variantIds as $variantId) {
                $this->discount($service, $variantId, $product['price'], $product['discount']);
            }
        }
    }

    /**
     * A demo text in every language the shop supports, the default one
     * first; a language without its own text gets the English one.
     *
     * @template T
     *
     * @param array{sk: T, en: T} $texts
     *
     * @return array<string, T> locale => text
     */
    private function localized(array $texts): array
    {
        $localized = [];

        foreach ([ShopLocales::default(), ...ShopLocales::prefixed()] as $locale) {
            $localized[$locale] = $texts[$locale] ?? $texts['en'];
        }

        return $localized;
    }

    /**
     * Backdates a price history: the regular price since 40 days ago, a
     * cheaper week 20 days ago, then the discount from today. The Omnibus
     * line then shows the cheaper week's price.
     */
    private function discount(ProductService $service, int $variantId, int $regular, int $discounted): void
    {
        $history = model(PriceHistoryModel::class, false);
        $now     = Time::now();

        $this->db->table('price_history')
            ->where('variant_id', $variantId)
            ->update(['valid_from' => PriceHistoryModel::toDateTime($now->subDays(40))]);

        $history->record($variantId, $regular - 100, $now->subDays(20));
        $history->record($variantId, $regular, $now->subDays(13));

        $service->changePrice($variantId, $discounted);

        model(ProductVariantModel::class, false)->update($variantId, ['compare_at_price_gross' => $regular]);
    }
}
