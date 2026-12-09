<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Libraries;

/**
 * How many pieces of a variant one cart may hold.
 *
 * Stock only limits a variant that tracks stock, does not allow
 * backorders and is not made to order; everything else is limited by
 * MAX_QUANTITY alone.
 *
 * @internal
 */
final class StockPolicy
{
    /**
     * Most pieces of one variant in a cart: high enough for orders from
     * businesses (hundreds of branded pens), still a bound on a typo.
     */
    public const int MAX_QUANTITY = 9999;

    public static function maxQuantity(bool $trackStock, bool $allowBackorder, int $stockOnHand, bool $madeToOrder = false): int
    {
        if (! $trackStock || $allowBackorder || $madeToOrder) {
            return self::MAX_QUANTITY;
        }

        return max(0, min(self::MAX_QUANTITY, $stockOnHand));
    }
}
