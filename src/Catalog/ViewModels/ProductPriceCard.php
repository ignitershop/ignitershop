<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\ViewModels;

use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Catalog\Models\ProductVariantModel;

/**
 * The "Price and stock" card of a product's Details tab. A product with a
 * single variant changes its price and stock right there; one with more
 * variants shows a summary (price range, total stock) and links to its
 * Variants tab.
 *
 * @internal
 */
final readonly class ProductPriceCard
{
    /**
     * @param list<ProductVariant> $variants
     */
    public function __construct(public int $productId, public array $variants)
    {
    }

    public static function forProduct(int $productId): self
    {
        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)
            ->where('product_id', $productId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return new self($productId, $variants);
    }

    /**
     * The only variant, when there is exactly one: its price and stock
     * are edited in the card.
     */
    public function single(): ?ProductVariant
    {
        return count($this->variants) === 1 ? $this->variants[0] : null;
    }

    public function count(): int
    {
        return count($this->variants);
    }

    /**
     * The form values of the single variant's prices, in euros.
     *
     * @return array{price: string, compare_at_price: string}
     */
    public function formValues(): array
    {
        $variant = $this->single();

        if (! $variant instanceof ProductVariant) {
            return ['price' => '', 'compare_at_price' => ''];
        }

        return [
            'price'            => Money::toEuros($variant->price_gross),
            'compare_at_price' => $variant->compare_at_price_gross === null ? '' : Money::toEuros($variant->compare_at_price_gross),
        ];
    }

    /**
     * The lowest and highest price of the variants, formatted; one price
     * when they are all the same, empty without variants.
     */
    public function priceRange(): string
    {
        if ($this->variants === []) {
            return '';
        }

        $prices = array_map(static fn (ProductVariant $variant): int => $variant->price_gross, $this->variants);
        $lowest = min($prices);
        $high   = max($prices);

        return $lowest === $high ? format_money($lowest) : format_money($lowest) . ' – ' . format_money($high);
    }

    /**
     * Whether any variant tracks its stock.
     */
    public function tracksStock(): bool
    {
        return array_any($this->variants, static fn ($variant) => $variant->track_stock);
    }

    /**
     * The stock of the variants that track it.
     */
    public function totalStock(): int
    {
        $total = 0;

        foreach ($this->variants as $variant) {
            if ($variant->track_stock) {
                $total += $variant->stock_on_hand;
            }
        }

        return $total;
    }
}
