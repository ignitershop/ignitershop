<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Services\ReviewStats;
use IgniterShop\Shop\Contracts\ProductRatingProviderInterface;
use Override;

/**
 * The storefront's ratings from approved reviews (Shop::$ratingProviders,
 * registered in Config\Registrar).
 */
class RatingProvider implements ProductRatingProviderInterface
{
    #[Override]
    public function ratings(array $productIds): array
    {
        return (new ReviewStats())->ratings($productIds);
    }

    #[Override]
    public function jsonLdReviews(int $productId, int $limit): array
    {
        return array_map(static fn (Review $review): array => array_filter([
            '@type'         => 'Review',
            'author'        => ['@type' => 'Person', 'name' => $review->author_name],
            'datePublished' => $review->created_at?->format('Y-m-d'),
            'reviewRating'  => ['@type' => 'Rating', 'ratingValue' => $review->rating, 'bestRating' => 5, 'worstRating' => 1],
            'name'          => $review->hasTitle() ? $review->title : null,
            'reviewBody'    => $review->body,
        ], static fn (mixed $value): bool => $value !== null), model(ReviewModel::class, false)->approvedFor($productId, $limit));
    }
}
