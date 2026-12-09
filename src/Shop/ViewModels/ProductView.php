<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Shop\Data\ProductPageContext;

/**
 * An active product with its variants, texts in the requested locale.
 *
 * @internal
 */
final readonly class ProductView
{
    /**
     * @param list<VariantView>                                        $variants
     * @param list<ImageView>                                          $images           in display order, the main image first
     * @param string                                                   $safetyInfo       GPSR warnings, plain text
     * @param string                                                   $careInstructions plain text
     * @param bool                                                     $isMadeToMeasure  no right of withdrawal
     * @param list<array{name: string, value: string}>                 $specs            parameters, in the admin's order
     * @param ProductRating|null                                       $rating           published rating, null without any
     * @param array<string, array<string, bool|float|int|string|null>> $extensions       storefront values of the product extensions, by key
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public string $shortDescription,
        public string $description,
        public string $metaTitle,
        public string $metaDescription,
        public array $variants,
        public array $images = [],
        public string $safetyInfo = '',
        public string $careInstructions = '',
        public bool $isMadeToMeasure = false,
        public array $specs = [],
        public ?ProductRating $rating = null,
        public array $extensions = [],
    ) {
    }

    /**
     * The description as safe HTML (Markdown, see docs/rich-text.md).
     */
    public function descriptionHtml(): string
    {
        return service('richText')->toHtml($this->description);
    }

    /**
     * Every variant is made with the customer's own text: the page offers
     * what an extension provides (shop.product.buy) instead of the cart.
     */
    public function isPersonalizedOnly(): bool
    {
        if ($this->variants === []) {
            return false;
        }

        return array_all($this->variants, static fn ($variant) => $variant->personalized);
    }

    /**
     * Whether some pieces of it are made with the customer's own text: a
     * product extension says it can be personalised (its storefront value
     * `personalizable`), or a variant is sold only personalised. Those
     * pieces cannot be returned without a reason; the rest can.
     */
    public function hasPersonalizedPieces(): bool
    {
        return $this->hasPersonalizedVariants()
            || array_any($this->extensions, static fn (array $values): bool => ($values['personalizable'] ?? false) === true);
    }

    /**
     * Some variant is sold only with the customer's own text.
     */
    public function hasPersonalizedVariants(): bool
    {
        return array_any($this->variants, static fn (VariantView $variant): bool => $variant->personalized);
    }

    /**
     * What the cells of the product page slots receive.
     */
    public function context(): ProductPageContext
    {
        return new ProductPageContext(
            $this->id,
            $this->name,
            $this->preselectedVariantId(),
            $this->isMadeToMeasure,
            array_values(array_map(
                static fn (VariantView $variant): int => $variant->id,
                array_filter($this->variants, static fn (VariantView $variant): bool => $variant->personalized),
            )),
            $this->isPersonalizedOnly(),
            $this->extensions,
        );
    }

    public function hasChoice(): bool
    {
        return count($this->variants) > 1;
    }

    /**
     * The one option the variants differ in (e.g. "Colour"), when each has
     * exactly that option: the page shows a compact picker of its values.
     * Null for several options or variants without options.
     */
    public function pickerOption(): ?string
    {
        if (! $this->hasChoice()) {
            return null;
        }

        $names = [];

        foreach ($this->variants as $variant) {
            if (count($variant->options) !== 1) {
                return null;
            }

            $names[$variant->options[0]['option']] = true;
        }

        return count($names) === 1 ? array_key_first($names) : null;
    }

    /**
     * Every variant costs the same (and has the same quantity prices), so
     * the price is shown once.
     */
    public function hasOnePrice(): bool
    {
        $first = $this->variants[0] ?? null;

        if ($first === null) {
            return true;
        }

        foreach ($this->variants as $variant) {
            if (! self::samePrice($variant->price, $first->price) || count($variant->tiers) !== count($first->tiers)) {
                return false;
            }

            foreach ($variant->tiers as $index => $tier) {
                if ($tier['min'] !== $first->tiers[$index]['min'] || ! self::samePrice($tier['price'], $first->tiers[$index]['price'])) {
                    return false;
                }
            }
        }

        return true;
    }

    public function isPurchasable(): bool
    {
        return $this->preselectedVariantId() !== null;
    }

    /**
     * The first variant that can be ordered, selected when the page opens.
     */
    public function preselectedVariantId(): ?int
    {
        foreach ($this->variants as $variant) {
            if ($variant->stock->isPurchasable()) {
                return $variant->id;
            }
        }

        return null;
    }

    public function mainImage(): ?ImageView
    {
        return $this->images[0] ?? null;
    }

    /**
     * Product identification for GPSR: the SKU of every variant.
     *
     * @return list<string>
     */
    public function skus(): array
    {
        return array_map(static fn (VariantView $variant): string => $variant->sku, $this->variants);
    }

    /**
     * Quantity prices of the variants for the live "at N pcs" line of the
     * product page: per variant, the amount shown per piece (without VAT
     * in a section for businesses). Null when no variant has any.
     *
     * @return array{net: bool, variants: array<int, array{base: int, tiers: list<array{min: int, price: int}>}>}|null
     */
    public function tierData(): ?array
    {
        $variants = [];
        $any      = false;

        foreach ($this->variants as $variant) {
            $any                    = $any || $variant->tiers !== [];
            $variants[$variant->id] = [
                'base'  => VariantView::shownAmount($variant->price),
                'tiers' => array_map(static fn (array $tier): array => ['min' => $tier['min'], 'price' => VariantView::shownAmount($tier['price'])], $variant->tiers),
            ];
        }

        return $any ? ['net' => $this->variants[0]->price->showsNet(), 'variants' => $variants] : null;
    }

    private static function samePrice(PriceTag $a, PriceTag $b): bool
    {
        return $a->priceGross === $b->priceGross && $a->compareAtGross === $b->compareAtGross && $a->lowestPriorGross === $b->lowestPriorGross;
    }
}
