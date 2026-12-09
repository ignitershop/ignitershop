<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

use IgniterShop\Shipping\Data\CartSummary;

/**
 * What a discount provider sees of a cart: the lines that can be bought
 * (with their VAT rate), the shipping price already quoted, the coupon
 * code stored on the cart and who is buying. Amounts are gross cents.
 */
final readonly class DiscountContext
{
    /**
     * @param list<CartLine> $lines         available lines only
     * @param int            $shippingGross price of the chosen shipping method, 0 when none is chosen
     * @param string|null    $email         the buyer's e-mail when known (always at order placement)
     * @param int|null       $userId        signed-in user, null for a guest
     */
    public function __construct(
        public array $lines,
        public CartSummary $summary,
        public int $shippingGross = 0,
        public ?string $shippingCode = null,
        public ?string $couponCode = null,
        public ?string $email = null,
        public ?int $userId = null,
    ) {
    }
}
