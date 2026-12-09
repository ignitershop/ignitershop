<?php

declare(strict_types=1);

namespace Tests\Support\Cart;

use IgniterShop\Cart\Contracts\DiscountProviderInterface;
use IgniterShop\Cart\Data\AppliedDiscount;
use IgniterShop\Cart\Data\CartLine;
use IgniterShop\Cart\Data\DiscountContext;
use IgniterShop\Cart\Data\DiscountResult;
use IgniterShop\Cart\Services\CartCalculator;

/**
 * Test provider: one discount of a fixed amount spread over every line in
 * proportion to its gross (or the given per-line amounts as they are),
 * plus an optional amount off shipping.
 */
final class SpreadDiscount implements DiscountProviderInterface
{
    public ?DiscountContext $context = null;

    /**
     * @param array<int, int>|null $lineAmounts item id => cents, instead of spreading $amount
     */
    public function __construct(
        private readonly int $amount = 0,
        private readonly int $shippingGross = 0,
        private readonly ?array $lineAmounts = null,
        private readonly string $name = 'Test discount',
        private readonly ?string $code = null,
    ) {
    }

    public function apply(DiscountContext $context): DiscountResult
    {
        $this->context = $context;
        $weights       = [];

        foreach ($context->lines as $line) {
            $weights[$line->itemId] = $line->lineTotalGross;
        }

        $amounts = $this->lineAmounts ?? array_filter(CartCalculator::allocate($this->amount, $weights), static fn (int $part): bool => $part > 0);

        return new DiscountResult([new AppliedDiscount(1, $this->name, $this->code, 'fixed_amount', $amounts, $this->shippingGross)]);
    }

    public function redeem(DiscountResult $result, int $orderId, DiscountContext $context): void
    {
    }

    /**
     * @param list<CartLine> $lines
     */
    public static function total(array $lines): int
    {
        return array_sum(array_map(static fn (CartLine $line): int => $line->discountGross, $lines));
    }
}
