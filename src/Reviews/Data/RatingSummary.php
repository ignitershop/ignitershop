<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Data;

use IgniterShop\Shop\ViewModels\ProductRating;

/**
 * The approved reviews of a product counted per star: the average, the
 * count and the distribution bars of the reviews section.
 */
final readonly class RatingSummary
{
    /**
     * @param array<int, int> $distribution stars (5 to 1) => number of reviews
     */
    public function __construct(
        public int $count,
        public int $sum,
        public array $distribution,
    ) {
    }

    public static function empty(): self
    {
        return new self(0, 0, [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]);
    }

    /**
     * From individual ratings (1 to 5); anything outside is ignored.
     *
     * @param list<int> $ratings
     */
    public static function fromRatings(array $ratings): self
    {
        $counts = [];

        foreach ($ratings as $rating) {
            $counts[$rating] = ($counts[$rating] ?? 0) + 1;
        }

        return self::fromCounts($counts);
    }

    /**
     * From the number of reviews per rating (stars => reviews); ratings
     * outside 1 to 5 and negative counts are ignored.
     *
     * @param array<int, int> $counts
     */
    public static function fromCounts(array $counts): self
    {
        $distribution = self::empty()->distribution;
        $count        = 0;
        $sum          = 0;

        foreach ($counts as $stars => $reviews) {
            if ($stars < 1 || $stars > ProductRating::MAX || $reviews < 1) {
                continue;
            }

            $distribution[$stars] += $reviews;
            $count += $reviews;
            $sum += $stars * $reviews;
        }

        return new self($count, $sum, $distribution);
    }

    /**
     * From a product_review_stats row.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $distribution = [];

        for ($star = ProductRating::MAX; $star >= 1; $star--) {
            $distribution[$star] = (int) ($row['rating_' . $star] ?? 0);
        }

        return new self((int) ($row['review_count'] ?? 0), (int) ($row['rating_sum'] ?? 0), $distribution);
    }

    public function rating(): ProductRating
    {
        return new ProductRating($this->count, $this->sum);
    }

    public function hasReviews(): bool
    {
        return $this->count > 0;
    }

    /**
     * Share of the reviews with this many stars, in whole percent, for the
     * width of its bar.
     */
    public function percent(int $stars): int
    {
        if ($this->count === 0) {
            return 0;
        }

        return (int) round(($this->distribution[$stars] ?? 0) * 100 / $this->count);
    }
}
