<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Reviews\Data\RatingSummary;
use IgniterShop\Reviews\Enums\ReviewStatus;
use IgniterShop\Shop\ViewModels\ProductRating;

/**
 * product_review_stats: the approved reviews of each product counted per
 * star. refresh() recounts one product from its reviews (called whenever a
 * review's status changes), so listings read the ratings of a whole page
 * of products in one query.
 *
 * @internal
 */
final readonly class ReviewStats
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Recounts the product's approved reviews; without any its row goes.
     */
    public function refresh(int $productId): RatingSummary
    {
        $rows = $this->db->table('reviews')
            ->select('rating, COUNT(*) AS reviews')
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::Approved->value)
            ->groupBy('rating')
            ->get()
            ->getResultArray();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['rating']] = (int) $row['reviews'];
        }

        $summary = RatingSummary::fromCounts($counts);
        $table   = $this->db->table('product_review_stats');

        if (! $summary->hasReviews()) {
            $table->where('product_id', $productId)->delete();

            return $summary;
        }

        $row = [
            'product_id'   => $productId,
            'review_count' => $summary->count,
            'rating_sum'   => $summary->sum,
            'updated_at'   => Time::now()->toDateTimeString(),
        ];

        foreach ($summary->distribution as $stars => $count) {
            $row['rating_' . $stars] = $count;
        }

        $table->replace($row);

        return $summary;
    }

    public function summary(int $productId): RatingSummary
    {
        $row = $this->db->table('product_review_stats')->where('product_id', $productId)->get()->getRowArray();

        return is_array($row) ? RatingSummary::fromRow($row) : RatingSummary::empty();
    }

    /**
     * Ratings of the products that have approved reviews.
     *
     * @param list<int> $productIds
     *
     * @return array<int, ProductRating>
     */
    public function ratings(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->table('product_review_stats')
            ->select('product_id, review_count, rating_sum')
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->where('review_count >', 0)
            ->get()
            ->getResultArray();

        $ratings = [];

        foreach ($rows as $row) {
            $ratings[(int) $row['product_id']] = new ProductRating((int) $row['review_count'], (int) $row['rating_sum']);
        }

        return $ratings;
    }
}
