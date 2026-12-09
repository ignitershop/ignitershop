<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Contracts;

use IgniterShop\Shop\ViewModels\ProductRating;

/**
 * Where the storefront gets product ratings from: the stars on product
 * cards, the line under the product name and the schema.org
 * aggregateRating and reviews. Registered in
 * `IgniterShop\Shop\Config\Shop::$ratingProviders` from a domain's Registrar;
 * without one the storefront shows no ratings.
 */
interface ProductRatingProviderInterface
{
    /**
     * Ratings of the given products, in one query. Products without any
     * published rating are left out.
     *
     * @param list<int> $productIds
     *
     * @return array<int, ProductRating> product id => rating
     */
    public function ratings(array $productIds): array;

    /**
     * Up to $limit published reviews of the product as schema.org Review
     * objects (newest first), for the product's JSON-LD.
     *
     * @return list<array<string, mixed>>
     */
    public function jsonLdReviews(int $productId, int $limit): array;
}
