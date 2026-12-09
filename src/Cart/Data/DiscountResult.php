<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

/**
 * What a discount provider gives a cart: the applied discounts, in the
 * order they were applied, and why the cart's coupon code gives nothing
 * (null when it applies or there is none).
 */
final readonly class DiscountResult
{
    /**
     * @param list<AppliedDiscount> $discounts
     */
    public function __construct(
        public array $discounts = [],
        public ?string $couponError = null,
    ) {
    }

    /**
     * The applied coupon code, null when no applied discount has one.
     */
    public function couponCode(): ?string
    {
        foreach ($this->discounts as $discount) {
            if ($discount->code !== null) {
                return $discount->code;
            }
        }

        return null;
    }
}
