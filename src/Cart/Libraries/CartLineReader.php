<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use CodeIgniter\Database\BaseConnection;
use IgniterShop\Cart\Config\Cart as CartConfig;
use IgniterShop\Cart\Contracts\InquiryLineProviderInterface;
use IgniterShop\Cart\Data\CartLineInput;
use IgniterShop\Catalog\Enums\Availability;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Services\PriceTiers;

/**
 * Reads a cart's items together with the live catalog data they are priced
 * with: price, stock, weight, tax class, name and option values in the
 * requested locale (falling back to the default locale, then the SKU or
 * option value code).
 *
 * Soft-deleted variants and products are read too, so their lines can be
 * shown as unavailable instead of silently disappearing.
 *
 * Made-to-measure quote lines (inquiry_id) are priced by the provider in
 * Cart::$inquiryLineProvider, from the quote. Lines come in item order.
 *
 * @internal
 * @no-final mocked in tests
 */
class CartLineReader
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return list<CartLineInput>
     */
    public function read(int $cartId, string $locale): array
    {
        $lines = [...$this->variantLines($cartId, $locale), ...$this->inquiryLines($cartId, $locale)];

        usort($lines, static fn (CartLineInput $a, CartLineInput $b): int => $a->itemId <=> $b->itemId);

        return $lines;
    }

    /**
     * Made-to-measure quote lines, priced by the configured provider. Without
     * one they are unavailable lines with no price.
     *
     * @return list<CartLineInput>
     */
    private function inquiryLines(int $cartId, string $locale): array
    {
        $rows = $this->db->table('cart_items')
            ->select('id, inquiry_id, quantity')
            ->where('cart_id', $cartId)
            ->where('inquiry_id IS NOT NULL')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $items = array_map(static fn (array $row): array => [
            'itemId'    => (int) $row['id'],
            'inquiryId' => (int) $row['inquiry_id'],
            'quantity'  => (int) $row['quantity'],
        ], $rows);

        $class = config(CartConfig::class)->inquiryLineProvider;

        if ($class !== null) {
            $provider = new $class();

            if ($provider instanceof InquiryLineProviderInterface) {
                return $provider->lines($items, $locale);
            }
        }

        return array_map(static fn (array $item): CartLineInput => new CartLineInput(
            itemId: $item['itemId'],
            variantId: null,
            productId: 0,
            sku: '',
            name: lang('Cart.madeToMeasure'),
            variantLabel: null,
            quantity: $item['quantity'],
            unitPriceGross: 0,
            weightGrams: 0,
            taxClassId: 0,
            purchasable: false,
            inquiryId: $item['inquiryId'],
        ), $items);
    }

    /**
     * @return list<CartLineInput>
     */
    private function variantLines(int $cartId, string $locale): array
    {
        $rows = $this->db->table('cart_items ci')
            ->select('ci.id AS item_id, ci.variant_id, ci.quantity')
            ->select('v.product_id, v.sku, v.price_gross, v.weight_g, v.track_stock, v.allow_backorder, v.stock_on_hand, v.availability, v.lead_time_days, v.deleted_at AS variant_deleted_at')
            ->select('p.status, p.tax_class_id, p.deleted_at AS product_deleted_at')
            ->join('product_variants v', 'v.id = ci.variant_id')
            ->join('products p', 'p.id = v.product_id')
            ->where('ci.cart_id', $cartId)
            ->orderBy('ci.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $locales = array_values(array_unique([$locale, config('App')->defaultLocale]));
        $names   = $this->productNames(array_values(array_unique(array_map(static fn (array $row): int => (int) $row['product_id'], $rows))), $locales);
        $labels  = $this->variantLabels(array_map(static fn (array $row): int => (int) $row['variant_id'], $rows), $locales);
        $tiers   = (new PriceTiers($this->db))->forVariants(array_map(static fn (array $row): int => (int) $row['variant_id'], $rows));
        $lines   = [];

        foreach ($rows as $row) {
            $variantId = (int) $row['variant_id'];
            $productId = (int) $row['product_id'];
            $quantity  = (int) $row['quantity'];
            $base      = (int) $row['price_gross'];

            $lines[] = new CartLineInput(
                itemId: (int) $row['item_id'],
                variantId: $variantId,
                productId: $productId,
                sku: (string) $row['sku'],
                name: $names[$productId] ?? (string) $row['sku'],
                variantLabel: $labels[$variantId] ?? null,
                quantity: $quantity,
                // A quantity price for as many pieces as the line has
                unitPriceGross: PriceTiers::unitPrice($base, $tiers[$variantId] ?? [], $quantity),
                weightGrams: (int) ($row['weight_g'] ?? 0),
                taxClassId: (int) $row['tax_class_id'],
                purchasable: $row['status'] === ProductStatus::Active->value
                    && $row['variant_deleted_at'] === null
                    && $row['product_deleted_at'] === null,
                trackStock: (int) $row['track_stock'] === 1,
                allowBackorder: (int) $row['allow_backorder'] === 1,
                stockOnHand: (int) $row['stock_on_hand'],
                basePriceGross: $base,
                nextTier: PriceTiers::nextTier($tiers[$variantId] ?? [], $quantity),
                madeToOrder: Availability::fromValue($row['availability'])->isMadeToOrder(),
                leadTimeDays: $row['lead_time_days'] === null ? null : (int) $row['lead_time_days'],
            );
        }

        return $lines;
    }

    /**
     * Product names in the first of the locales that has one.
     *
     * @param list<int>    $productIds
     * @param list<string> $locales    in order of preference
     *
     * @return array<int, string>
     */
    private function productNames(array $productIds, array $locales): array
    {
        $rows = $this->db->table('product_translations')
            ->select('product_id, locale, name')
            ->whereIn('product_id', $productIds)
            ->whereIn('locale', $locales)
            ->get()
            ->getResultArray();

        $names = [];

        foreach ($this->preferred($rows, 'product_id', $locales) as $productId => $row) {
            $names[$productId] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * Option values of each variant joined into a label, e.g. "M / Red",
     * in the order of the options.
     *
     * @param list<int>    $variantIds
     * @param list<string> $locales    in order of preference
     *
     * @return array<int, string>
     */
    private function variantLabels(array $variantIds, array $locales): array
    {
        $values = $this->db->table('variant_option_values vov')
            ->select('vov.variant_id, ov.id AS option_value_id, ov.code')
            ->join('option_values ov', 'ov.id = vov.option_value_id')
            ->join('options o', 'o.id = ov.option_id')
            ->whereIn('vov.variant_id', $variantIds)
            ->orderBy('o.position', 'ASC')
            ->orderBy('o.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($values === []) {
            return [];
        }

        $translations = $this->db->table('option_value_translations')
            ->select('option_value_id, locale, name')
            ->whereIn('option_value_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['option_value_id'], $values))))
            ->whereIn('locale', $locales)
            ->get()
            ->getResultArray();

        $names = $this->preferred($translations, 'option_value_id', $locales);
        $parts = [];

        foreach ($values as $value) {
            $valueId = (int) $value['option_value_id'];

            $parts[(int) $value['variant_id']][] = isset($names[$valueId]) ? (string) $names[$valueId]['name'] : (string) $value['code'];
        }

        return array_map(static fn (array $labels): string => implode(' / ', $labels), $parts);
    }

    /**
     * One translation row per owner id: the one in the most preferred locale.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string>               $locales
     *
     * @return array<int, array<string, mixed>>
     */
    private function preferred(array $rows, string $key, array $locales): array
    {
        $rank   = array_flip($locales);
        $chosen = [];

        foreach ($rows as $row) {
            $id = (int) $row[$key];

            if (! isset($chosen[$id]) || $rank[$row['locale']] < $rank[$chosen[$id]['locale']]) {
                $chosen[$id] = $row;
            }
        }

        return $chosen;
    }
}
