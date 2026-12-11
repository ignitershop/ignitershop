<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Cells;

use IgniterShop\Reviews\Config\Reviews as ReviewsConfig;
use IgniterShop\Reviews\Libraries\ReviewPhotoViews;
use IgniterShop\Reviews\Models\ReviewModel;
use IgniterShop\Reviews\Services\ReviewStats;

/**
 * The reviews section of the product page. The Shop domain renders it by
 * name with view_cell(), so the Shop does not depend on Reviews.
 *
 * @internal
 */
final class ProductReviews
{
    /**
     * @param array{productId: int|string} $params
     */
    public function section(array $params): string
    {
        $productId = (int) $params['productId'];
        $config    = ReviewsConfig::current();
        $perPage   = $config->perPage;

        $reviews = model(ReviewModel::class, false)->approvedFor($productId, $perPage + 1);

        return view('IgniterShop\Reviews\Views\Shop\_section', [
            'summary'   => (new ReviewStats())->summary($productId),
            'reviews'   => $reviews,
            'photos'    => ReviewPhotoViews::of($reviews),
            'perPage'   => $perPage,
            'productId' => $productId,
            // The e-mail with the review link is only sent to every buyer when requests are on and need no marketing consent
            'emailed' => $config->requestsEnabled && ! $config->requireMarketingConsent,
        ], ['saveData' => false]);
    }
}
