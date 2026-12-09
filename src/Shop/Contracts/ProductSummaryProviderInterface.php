<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Contracts;

use IgniterShop\Shop\ViewModels\ProductSummary;

/**
 * What a storefront page outside the Shop domain shows of a product: its
 * name, link, main photo and price, as the storefront prices it. The cart
 * (photos and links of its lines) and the wishlist page read products
 * through it, so they do not depend on the Shop domain, which depends on
 * them.
 *
 * The Shop domain registers its implementation in
 * `IgniterShop\Cart\Config\Cart::$productSummaryProvider` and
 * `IgniterShop\Wishlist\Config\Wishlist::$productSummaryProvider` from its
 * Registrar. Without one the cart shows no photos or links and the
 * wishlist page lists nothing.
 */
interface ProductSummaryProviderInterface
{
    /**
     * Summaries of the given products in the given order; products a
     * customer may not see (inactive, deleted) are left out.
     *
     * @param list<int> $productIds
     *
     * @return list<ProductSummary>
     */
    public function summaries(array $productIds, string $locale): array;
}
