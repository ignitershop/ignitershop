<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

/**
 * How far a cart is from free shipping: the lowest `free_from_gross`
 * threshold among the methods offered for it. Amounts are gross cents.
 */
final readonly class FreeShippingProgress
{
    public function __construct(
        public int $thresholdGross,
        public int $subtotalGross,
    ) {
    }

    /**
     * Progress towards the cheapest threshold of the offered methods, or
     * null when none of them has one.
     *
     * @param list<ShippingQuote> $quotes methods available for the cart
     */
    public static function fromQuotes(array $quotes, int $subtotalGross): ?self
    {
        $thresholds = [];

        foreach ($quotes as $quote) {
            if ($quote->freeFromGross !== null && $quote->freeFromGross > 0) {
                $thresholds[] = $quote->freeFromGross;
            }
        }

        return $thresholds === [] ? null : new self(min($thresholds), max(0, $subtotalGross));
    }

    /**
     * What is still missing to the threshold; 0 once it is reached.
     */
    public function remainingGross(): int
    {
        return max(0, $this->thresholdGross - $this->subtotalGross);
    }

    public function isReached(): bool
    {
        return $this->remainingGross() === 0;
    }

    /**
     * Whole percent of the way, 0 to 100, for a <progress> element.
     */
    public function percent(): int
    {
        return min(100, intdiv($this->subtotalGross * 100, $this->thresholdGross));
    }
}
