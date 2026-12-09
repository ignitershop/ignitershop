<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Contracts;

use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Cart\Exceptions\DiscountUnavailableException;

/**
 * The discount step of CartCalculator. The default (NoDiscount) gives
 * nothing; the Discounts domain selects its own implementation in the
 * `Cart` config (`discountProvider`) through its Registrar.
 */
interface DiscountProviderInterface
{
    /**
     * The discounts the cart gets. The calculator never lets a line's
     * amount exceed the line, nor the waived shipping exceed the shipping
     * price.
     */
    public function apply(DiscountContext $context): DiscountResult;

    /**
     * Records the use of the applied discounts for a placed order. Called
     * inside the order placement transaction, after the order row exists,
     * so limits can be checked again under a row lock.
     *
     * @throws DiscountUnavailableException when a discount can no longer be used (a limit was reached meanwhile)
     */
    public function redeem(DiscountResult $result, int $orderId, DiscountContext $context): void;
}
