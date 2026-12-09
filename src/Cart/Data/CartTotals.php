<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

use IgniterShop\Payments\Data\PaymentOption;
use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\ShippingQuote;

/**
 * Result of CartCalculator. Every amount is gross cents (VAT included).
 *
 *     totalGross = subtotalGross + shippingGross + paymentFeeGross - discountGross
 *
 * The VAT breakdown covers the whole total: shipping, the payment fee and
 * the discount are split over the VAT rates of the lines in proportion to
 * their gross, so its gross column adds up to totalGross.
 *
 * When the seller is not a VAT payer ($vatPayer false) there is no VAT:
 * totalVat is 0, the breakdown is empty and the lines carry no rate.
 *
 * discountGross is what discounts take off the goods. A free-shipping
 * discount does not count there: it sets shippingGross to 0 and keeps
 * the waived price in shippingDiscountGross.
 */
final readonly class CartTotals
{
    /**
     * @param list<CartLine>                                                                                                                                                    $lines            lines that can be bought; only these are counted
     * @param list<CartLine>                                                                                                                                                    $unavailableLines lines with an issue (inactive, out of stock)
     * @param list<VatBreakdownLine>                                                                                                                                            $vatBreakdown     one entry per rate, highest rate first
     * @param ShippingQuote|null                                                                                                                                                $shipping         the chosen method, null when none is chosen or it is not available
     * @param PaymentOption|null                                                                                                                                                $payment          the chosen method, null when none is chosen or it is not available
     * @param list<array{id: int|null, name: string, code: string|null, type: string, gross: int, shipping_gross: int, rates: list<array{rate: string, gross: int, vat: int}>}> $discounts
     *                                                                                                                                                                                            applied discounts as stored on an order: goods gross, waived shipping and, for a VAT payer, the goods part per rate
     */
    public function __construct(
        public array $lines,
        public array $unavailableLines,
        public int $subtotalGross,
        public int $shippingGross,
        public int $paymentFeeGross,
        public int $discountGross,
        public int $totalGross,
        public int $totalVat,
        public array $vatBreakdown,
        public CartSummary $summary,
        public ?ShippingQuote $shipping = null,
        public ?PaymentOption $payment = null,
        public bool $vatPayer = true,
        public array $discounts = [],
        public int $shippingDiscountGross = 0,
        public DiscountResult $discountResult = new DiscountResult(),
    ) {
    }

    /**
     * Why the cart's coupon code gives nothing, null when it applies or
     * there is none.
     */
    public function couponError(): ?string
    {
        return $this->discountResult->couponError;
    }

    /**
     * The coupon code that applies, null when none does.
     */
    public function appliedCouponCode(): ?string
    {
        return $this->discountResult->couponCode();
    }

    /**
     * No lines at all, available or not.
     */
    public function isEmpty(): bool
    {
        return $this->lines === [] && $this->unavailableLines === [];
    }

    public function hasUnavailableLines(): bool
    {
        return $this->unavailableLines !== [];
    }

    /**
     * Every line, available ones first, for listing the cart.
     *
     * @return list<CartLine>
     */
    public function allLines(): array
    {
        $lines = [...$this->lines, ...$this->unavailableLines];
        usort($lines, static fn (CartLine $a, CartLine $b): int => $a->itemId <=> $b->itemId);

        return $lines;
    }

    /**
     * Pieces in the cart that can be bought.
     */
    public function itemCount(): int
    {
        return $this->summary->itemCount;
    }

    /**
     * The breakdown as stored on an order (vat_breakdown JSON).
     *
     * @return list<array{rate: string, gross: int, net: int, vat: int}>
     */
    public function vatBreakdownArray(): array
    {
        return array_map(static fn (VatBreakdownLine $line): array => $line->toArray(), $this->vatBreakdown);
    }
}
