<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Libraries;

use IgniterShop\Catalog\Libraries\ImageRenditions;
use IgniterShop\Reviews\Config\ReviewPhotos;
use IgniterShop\Reviews\Entities\Review;
use IgniterShop\Reviews\Models\ReviewPhotoModel;

/**
 * The photos of a list of reviews as the views render them: a small
 * thumbnail under the review and the large image for the full view.
 *
 * @internal
 */
final readonly class ReviewPhotoViews
{
    /**
     * The storefront links to the public files, which exist only for an
     * approved review; the admin links to the photo route
     * (`admin-review-photo`), which also serves pending and rejected ones.
     *
     * @param list<Review> $reviews
     *
     * @return array<int, list<array{thumb: string, thumbWidth: int, thumbHeight: int, full: string}>> review id => photos
     */
    public static function of(array $reviews, bool $admin = false): array
    {
        $ids = array_values(array_filter(array_map(static fn (Review $review): int => (int) $review->id, $reviews)));

        if ($ids === []) {
            return [];
        }

        $renditions = new ImageRenditions(config(ReviewPhotos::class));
        $views      = [];

        foreach (model(ReviewPhotoModel::class, false)->ofReviews($ids) as $reviewId => $photos) {
            foreach ($photos as $photo) {
                $widths = $renditions->widths($photo->width);

                if ($widths === []) {
                    continue;
                }

                $full = $widths[count($widths) - 1];

                $views[$reviewId][] = [
                    'thumb'       => $admin ? url_to('admin-review-photo', $photo->id, $widths[0]) : $renditions->url($photo->path, $widths[0], ImageRenditions::JPEG),
                    'thumbWidth'  => $widths[0],
                    'thumbHeight' => ImageRenditions::heightFor($widths[0], $photo->width, $photo->height),
                    'full'        => $admin ? url_to('admin-review-photo', $photo->id, $full) : $renditions->url($photo->path, $full, ImageRenditions::JPEG),
                ];
            }
        }

        return $views;
    }
}
