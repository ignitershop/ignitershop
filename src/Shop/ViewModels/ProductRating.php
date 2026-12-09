<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use NumberFormatter;

/**
 * The published rating of a product: how many ratings (1 to 5 stars) it
 * has and their sum, so the average is computed in one place.
 */
final readonly class ProductRating
{
    public const int MAX = 5;

    public function __construct(
        public int $count,
        public int $sum,
    ) {
    }

    public function hasRatings(): bool
    {
        return $this->count > 0;
    }

    /**
     * The average to one decimal place, e.g. 4.7; 0.0 without ratings.
     */
    public function average(): float
    {
        return $this->count > 0 ? round($this->sum / $this->count, 1) : 0.0;
    }

    /**
     * The average as written in the locale ("4,7" where the decimal mark is a comma).
     */
    public function formattedAverage(string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 1);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 1);

        return (string) $formatter->format($this->average());
    }

    /**
     * Whole stars to fill: the average rounded to the nearest star.
     */
    public function filledStars(): int
    {
        return (int) min(self::MAX, max(0, round($this->average())));
    }
}
