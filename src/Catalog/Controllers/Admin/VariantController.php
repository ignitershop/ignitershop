<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use IgniterShop\Catalog\Config\Stock;
use IgniterShop\Catalog\Entities\Option;
use IgniterShop\Catalog\Entities\OptionValue;
use IgniterShop\Catalog\Entities\PriceHistoryEntry;
use IgniterShop\Catalog\Entities\Product;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Enums\Availability;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Models\OptionModel;
use IgniterShop\Catalog\Models\OptionValueModel;
use IgniterShop\Catalog\Models\PriceHistoryModel;
use IgniterShop\Catalog\Models\ProductModel;
use IgniterShop\Catalog\Models\ProductVariantModel;
use IgniterShop\Catalog\Services\PriceHistoryService;
use IgniterShop\Catalog\Services\PriceTiers;
use IgniterShop\Catalog\Services\ProductService;
use IgniterShop\Catalog\Services\StockService;
use IgniterShop\Core\Services\RunsInTransaction;

/**
 * Variants of a product: SKU, price, stock and the option values they are
 * made of. A price always goes through ProductService::changePrice(), so
 * every change lands in price_history (Omnibus).
 */
class VariantController extends AdminController
{
    use RunsInTransaction;

    public function new(int $productId): string
    {
        $product = $this->findProduct($productId);

        return $this->form($product, null, [
            'sku'              => '',
            'price'            => '',
            'compare_at_price' => '',
            'stock_on_hand'    => '0',
            'track_stock'      => '1',
            'allow_backorder'  => '0',
            'availability'     => Availability::InStock->value,
            'lead_time_days'   => '',
            'weight_g'         => '',
            'gtin'             => '',
            'position'         => '0',
            'options'          => [],
        ]);
    }

    public function create(int $productId): RedirectResponse|string
    {
        $product = $this->findProduct($productId);

        if (! $this->validate($this->rules(null))) {
            return $this->form($product, null, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $this->transaction(Database::connect(), function () use ($product, $productId): void {
                $sku       = $this->postString('sku');
                $variantId = (new ProductService())->addVariant($productId, [
                    ...$this->postedFields(),
                    'sku'           => $sku !== '' ? $sku : $this->skuFor($product),
                    'price_gross'   => Money::toCents($this->postString('price')),
                    'stock_on_hand' => (int) $this->postString('stock_on_hand'),
                ], StockReason::Manual, $this->userId());

                $this->saveOptionValues($variantId);
                (new PriceTiers())->save($variantId, $this->postedTiers());
            });
        } catch (CatalogValidationException $e) {
            return $this->form($product, null, $this->request->getPost(), $this->formErrors($e->getErrors()));
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.variants.created'), $productId)->with('tab', 'variants');
    }

    public function edit(int $productId, int $variantId): string
    {
        $product = $this->findProduct($productId);
        $variant = $this->findVariant($productId, $variantId);

        return $this->form($product, $variant, [
            'sku'              => $variant->sku,
            'price'            => Money::toEuros($variant->price_gross),
            'compare_at_price' => $variant->compare_at_price_gross === null ? '' : Money::toEuros($variant->compare_at_price_gross),
            'track_stock'      => $variant->track_stock ? '1' : '0',
            'allow_backorder'  => $variant->allow_backorder ? '1' : '0',
            'availability'     => $variant->availabilityEnum()->value,
            'lead_time_days'   => $variant->lead_time_days === null ? '' : (string) $variant->lead_time_days,
            'weight_g'         => $variant->weight_g === null ? '' : (string) $variant->weight_g,
            'gtin'             => (string) $variant->gtin,
            'position'         => (string) $variant->position,
            'options'          => array_map(strval(...), $this->optionValueIdsOf($variantId)),
            'tiers'            => array_map(static fn (array $tier): array => ['min' => (string) $tier['min'], 'price' => Money::toEuros($tier['price'])], (new PriceTiers())->forVariants([$variantId])[$variantId] ?? []),
        ]);
    }

    public function update(int $productId, int $variantId): RedirectResponse|string
    {
        $product = $this->findProduct($productId);
        $variant = $this->findVariant($productId, $variantId);

        if (! $this->validate($this->rules($variantId))) {
            return $this->form($product, $variant, $this->request->getPost(), $this->validator->getErrors());
        }

        try {
            $this->transaction(Database::connect(), function () use ($variantId): void {
                $variants = model(ProductVariantModel::class, false);

                // id is only there for the {id} placeholder of the SKU rule.
                if (! $variants->update($variantId, ['id' => $variantId, ...$this->postedFields()])) {
                    throw CatalogValidationException::withErrors($variants->errors());
                }

                (new ProductService())->changePrice($variantId, Money::toCents($this->postString('price')));
                $this->saveStock($variantId);

                $this->saveOptionValues($variantId);
                (new PriceTiers())->save($variantId, $this->postedTiers());
            });
        } catch (CatalogValidationException $e) {
            return $this->form($product, $variant, $this->request->getPost(), $this->formErrors($e->getErrors()));
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.variants.updated'), $productId)->with('tab', 'variants');
    }

    public function delete(int $productId, int $variantId): RedirectResponse
    {
        $this->findProduct($productId);
        $this->findVariant($productId, $variantId);

        try {
            (new ProductService())->deleteVariant($variantId);
        } catch (CatalogValidationException $e) {
            return $this->failure('admin-catalog-variant-edit', implode(' ', $e->getErrors()), $productId, $variantId);
        }

        return $this->success('admin-catalog-product-edit', lang('Catalog.admin.variants.deleted'), $productId)->with('tab', 'variants');
    }

    /**
     * The rules of a variant's price and original price, shared with the
     * price card of the product page (ProductController::price()).
     *
     * @return array{price: array{label: string, rules: string}, compare_at_price: array{label: string, rules: string}}
     */
    public static function priceRules(): array
    {
        return [
            'price'            => ['label' => lang('Catalog.fields.price_gross'), 'rules' => 'required|euros'],
            'compare_at_price' => ['label' => lang('Catalog.fields.compare_at_price_gross'), 'rules' => 'permit_empty|euros|euros_greater_than[price]'],
        ];
    }

    /**
     * @return array<string, array{label: string, rules: string}|string>
     */
    private function rules(?int $variantId): array
    {
        // A new variant may leave the SKU empty: it is made from the product's (skuFor())
        $unique = $variantId === null ? 'permit_empty|is_unique[product_variants.sku]' : 'required|is_unique[product_variants.sku,id,' . $variantId . ']';

        return [
            'sku' => ['label' => lang('Catalog.fields.sku'), 'rules' => $unique . '|max_length[64]|regex_match[/^[A-Za-z0-9._-]+$/]'],
            ...self::priceRules(),
            'stock_on_hand'   => ['label' => lang('Catalog.fields.stock_on_hand'), 'rules' => 'permit_empty|integer|greater_than_equal_to[-2147483648]|less_than_equal_to[2147483647]'],
            'track_stock'     => 'permit_empty|in_list[0,1]',
            'allow_backorder' => 'permit_empty|in_list[0,1]',
            'availability'    => ['label' => lang('Catalog.fields.availability'), 'rules' => 'permit_empty|in_list[' . Availability::list() . ']'],
            'lead_time_days'  => ['label' => lang('Catalog.fields.lead_time_days'), 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[' . config(Stock::class)->maxLeadTimeDays . ']'],
            'weight_g'        => ['label' => lang('Catalog.fields.weight_g'), 'rules' => 'permit_empty|is_natural|less_than_equal_to[4294967295]'],
            'gtin'            => ['label' => lang('Catalog.fields.gtin'), 'rules' => 'permit_empty|gtin'],
            'position'        => ['label' => lang('Catalog.fields.position'), 'rules' => 'permit_empty|integer'],
            'options.*'       => ['label' => lang('Catalog.admin.options.title'), 'rules' => 'permit_empty|is_natural_no_zero|is_not_unique[option_values.id]'],
            'tiers.*.min'     => ['label' => lang('Catalog.tiers.min'), 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[999999]'],
            'tiers.*.price'   => ['label' => lang('Catalog.tiers.price'), 'rules' => 'permit_empty|euros'],
        ];
    }

    /**
     * A free SKU for a new variant: the SKU of the product's default variant
     * (or its name) followed by the chosen option values, e.g. TRICKO-1-M.
     */
    private function skuFor(Product $product): string
    {
        $default = model(ProductVariantModel::class, false)->where('product_id', (int) $product->id)->where('is_default', 1)->first();
        $parts   = [$default instanceof ProductVariant ? $default->sku : $this->translated($product)];
        $chosen  = array_filter(array_map(intval(...), array_filter((array) $this->request->getPost('options'), is_scalar(...))));

        if ($chosen !== []) {
            /** @var list<OptionValue> $values */
            $values = model(OptionValueModel::class, false)->withAllTranslations()->whereIn('id', array_values($chosen))->orderBy('position', 'ASC')->findAll();

            foreach ($values as $value) {
                $parts[] = $value->code !== '' ? $value->code : $this->translated($value);
            }
        }

        return (new ProductService())->skuFor(implode(' ', $parts));
    }

    /**
     * The validated variant fields except the price.
     *
     * @return array<string, int|string|null>
     */
    private function postedFields(): array
    {
        return [
            'sku'                    => $this->postString('sku'),
            'compare_at_price_gross' => Money::toCentsOrNull($this->postString('compare_at_price')),
            'track_stock'            => $this->postFlag('track_stock'),
            'allow_backorder'        => $this->postFlag('allow_backorder'),
            'availability'           => Availability::fromValue($this->postString('availability'))->value,
            'lead_time_days'         => $this->postIntOrNull('lead_time_days'),
            'weight_g'               => $this->postIntOrNull('weight_g'),
            'gtin'                   => $this->postString('gtin') === '' ? null : $this->postString('gtin'),
            'position'               => (int) $this->postString('position'),
        ];
    }

    /**
     * A stock count sent with the form (the edit page changes stock in its
     * movements card instead) is set through StockService when it differs
     * from the count the form was shown with (stock_seen), or from the
     * current one without it, so saving a price never undoes an order.
     */
    private function saveStock(int $variantId): void
    {
        $posted = $this->postString('stock_on_hand');

        if ($posted === '') {
            return;
        }

        $service = new StockService();
        $seen    = $this->postString('stock_seen');
        $seen    = $seen === '' ? $service->current($variantId) : (int) $seen;

        if ((int) $posted !== $seen) {
            $service->set($variantId, (int) $posted, StockReason::Manual, null, null, $this->userId());
        }
    }

    private function userId(): ?int
    {
        $userId = auth()->id();

        return $userId === null ? null : (int) $userId;
    }

    /**
     * The quantity prices of the form; a row with neither field filled in
     * is left out, so an empty spare row does not count.
     *
     * @return list<array{min: int, price: int}>
     */
    private function postedTiers(): array
    {
        $tiers = [];

        foreach ((array) $this->request->getPost('tiers') as $row) {
            if (! is_array($row)) {
                continue;
            }

            $min   = trim((string) ($row['min'] ?? ''));
            $price = trim((string) ($row['price'] ?? ''));

            if ($min === '' && $price === '') {
                continue;
            }

            $tiers[] = ['min' => (int) $min, 'price' => Money::isValidEuros($price) ? Money::toCents($price) : 0];
        }

        return $tiers;
    }

    /**
     * Replaces the option values a variant is made of: at most one value
     * per option, and the value must belong to the option it was chosen for.
     *
     * @throws CatalogValidationException
     */
    private function saveOptionValues(int $variantId): void
    {
        $chosen = [];

        foreach ((array) $this->request->getPost('options') as $optionId => $valueId) {
            if (is_scalar($valueId) && (string) $valueId !== '') {
                $chosen[(int) $optionId] = (int) $valueId;
            }
        }

        (new ProductService())->setOptionValues($variantId, $chosen);
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors
     */
    private function form(Product $product, ?ProductVariant $variant, array $form, array $errors = []): string
    {
        $variantId = $variant === null ? null : (int) $variant->id;

        return view('IgniterShop\Catalog\Views\Admin\variants\form', [
            'product'     => $product,
            'productName' => $this->translated($product),
            'variant'     => $variant,
            'form'        => $form,
            'errors'      => $errors,
            'options'     => $this->optionChoices(),
            'action'      => $variantId === null
                ? url_to('admin-catalog-variant-create', (int) $product->id)
                : url_to('admin-catalog-variant-update', (int) $product->id, $variantId),
            'priceHistory' => $variantId === null ? [] : $this->priceHistoryRows($variantId),
            'stockCard'    => $variant === null ? null : StockController::cardData($variant),
            'availability' => array_combine(
                array_map(static fn (Availability $case): string => $case->value, Availability::cases()),
                array_map(static fn (Availability $case): string => $case->label(), Availability::cases()),
            ),
            'lowestPrice' => $variantId === null ? '' : $this->formatPrice((new PriceHistoryService())->lowestPriceBeforeCurrent($variantId)),
        ]);
    }

    /**
     * Every option with its values, for one select per option.
     *
     * @return list<array{id: int, name: string, values: array<int, string>}>
     */
    private function optionChoices(): array
    {
        /** @var list<Option> $options */
        $options = model(OptionModel::class, false)->withAllTranslations()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();

        if ($options === []) {
            return [];
        }

        /** @var list<OptionValue> $values */
        $values   = model(OptionValueModel::class, false)->withAllTranslations()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
        $byOption = [];

        foreach ($values as $value) {
            $byOption[$value->option_id][(int) $value->id] = $this->translated($value);
        }

        return array_map(fn (Option $option): array => [
            'id'     => (int) $option->id,
            'name'   => $this->translated($option),
            'values' => $byOption[(int) $option->id] ?? [],
        ], $options);
    }

    /**
     * @return list<array{price: string, validFrom: string}>
     */
    private function priceHistoryRows(int $variantId): array
    {
        /** @var list<PriceHistoryEntry> $entries */
        $entries = model(PriceHistoryModel::class, false)
            ->where('variant_id', $variantId)
            ->orderBy('valid_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll(50);

        return array_map(fn (PriceHistoryEntry $entry): array => [
            'price'     => $this->formatPrice($entry->price_gross),
            'validFrom' => $entry->valid_from->toDateTimeString(),
        ], $entries);
    }

    /**
     * @return list<int>
     */
    private function optionValueIdsOf(int $variantId): array
    {
        $rows = Database::connect()->table('variant_option_values')
            ->select('option_values.option_id, option_values.id')
            ->join('option_values', 'option_values.id = variant_option_values.option_value_id')
            ->where('variant_option_values.variant_id', $variantId)
            ->get()
            ->getResultArray();

        $ids = [];

        foreach ($rows as $row) {
            $ids[(int) $row['option_id']] = (int) $row['id'];
        }

        return $ids;
    }

    /**
     * Model errors keyed like the form fields.
     *
     * @param array<string, string> $errors
     *
     * @return array<string, string>
     */
    private function formErrors(array $errors): array
    {
        $mapped = [];

        foreach ($errors as $field => $message) {
            $key = match ($field) {
                'price_gross'            => 'price',
                'compare_at_price_gross' => 'compare_at_price',
                default                  => $field,
            };
            $mapped[$key] = $message;
        }

        return $mapped;
    }

    private function findProduct(int $productId): Product
    {
        $product = model(ProductModel::class, false)->withDeleted()->withAllTranslations()->find($productId);

        if (! $product instanceof Product) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $product;
    }

    private function findVariant(int $productId, int $variantId): ProductVariant
    {
        $variant = model(ProductVariantModel::class, false)->where('product_id', $productId)->find($variantId);

        if (! $variant instanceof ProductVariant) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $variant;
    }
}
