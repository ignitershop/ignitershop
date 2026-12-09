<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

use IgniterShop\Cart\Entities\Cart;

/**
 * A cart that is due for a reminder: where it goes and which reminder it
 * is (1 or 2), with the lines that can still be bought.
 */
final readonly class ReminderCandidate
{
    public function __construct(
        public Cart $cart,
        public string $email,
        public int $number,
        public CartTotals $totals,
    ) {
    }
}
