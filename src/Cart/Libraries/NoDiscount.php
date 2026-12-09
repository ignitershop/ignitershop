<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;

/**
 * Default without a discounts domain: nothing is discounted and every
 * coupon code is refused.
 */
class NoDiscount implements DiscountProviderInterface
{
    public function apply(DiscountContext $context): DiscountResult
    {
        return new DiscountResult([], $context->couponCode !== null ? lang('Cart.coupon.invalid') : null);
    }

    public function redeem(DiscountResult $result, int $orderId, DiscountContext $context): void
    {
    }
}
