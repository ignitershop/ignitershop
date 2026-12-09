<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Contracts\ProductSummaryProviderInterface;
use IgniterShop\Shop\Services\StorefrontCatalog;
use IgniterShop\Shop\ViewModels\ProductCard;
use IgniterShop\Shop\ViewModels\ProductSummary;
use Override;

/**
 * The storefront's product cards as summaries for the cart and the
 * wishlist (registered as their `productSummaryProvider`).
 */
class StorefrontProductSummaries implements ProductSummaryProviderInterface
{
    public function __construct(private readonly ?StorefrontCatalog $catalog = null)
    {
    }

    /**
     * @param list<int> $productIds
     *
     * @return list<ProductSummary>
     */
    #[Override]
    public function summaries(array $productIds, string $locale): array
    {
        if ($productIds === []) {
            return [];
        }

        $cards = ($this->catalog ?? new StorefrontCatalog())->cardsFor($productIds, $locale);

        return array_map(static fn (ProductCard $card): ProductSummary => new ProductSummary(
            id: $card->id,
            name: $card->name,
            slug: $card->slug,
            price: $card->price->showsNet() ? (int) $card->price->priceNet : $card->price->priceGross,
            priceVaries: $card->priceVaries,
            image: $card->image,
        ), $cards);
    }
}
