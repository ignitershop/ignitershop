<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Libraries;

use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Discounts\Contracts\StackingPolicyInterface;

/**
 * Discounts never stack: a valid coupon replaces every automatic
 * discount; without one, the automatic discount worth the most applies
 * (goods and shipping together; on a tie the older rule).
 */
class BestSingleDiscount implements StackingPolicyInterface
{
    public function select(array $automatic, ?AppliedDiscount $coupon): array
    {
        if ($coupon instanceof AppliedDiscount) {
            return [$coupon];
        }

        $best = null;

        foreach ($automatic as $discount) {
            if ($discount->valueGross() > 0 && (! $best instanceof AppliedDiscount || $discount->valueGross() > $best->valueGross())) {
                $best = $discount;
            }
        }

        return $best instanceof AppliedDiscount ? [$best] : [];
    }
}
