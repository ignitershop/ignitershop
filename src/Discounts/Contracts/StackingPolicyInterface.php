<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Contracts;

use IgniterShop\Cart\Data\AppliedDiscount;

/**
 * Decides which of the discounts a cart qualifies for are applied, and in
 * which order. Each candidate was computed alone on the whole cart; the
 * chosen ones are then applied one after another, each on what the
 * previous ones left. Selected in the Discounts config (`stackingPolicy`).
 */
interface StackingPolicyInterface
{
    /**
     * @param list<AppliedDiscount> $automatic automatic discounts the cart qualifies for
     * @param AppliedDiscount|null  $coupon    the cart's valid coupon, null when none
     *
     * @return list<AppliedDiscount> the discounts to apply, in order
     */
    public function select(array $automatic, ?AppliedDiscount $coupon): array;
}
