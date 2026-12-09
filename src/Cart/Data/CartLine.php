<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

use IgniterShop\Cart\Enums\LineIssue;
use IgniterShop\Catalog\Enums\Availability;

/**
 * A priced cart line. Amounts are gross cents; the VAT is derived from
 * the line total and rounded per line.
 *
 * A made-to-measure quote line has no variant (variantId null) and carries
 * its inquiry id; its price and quantity come from the quote.
 *
 * A line with an issue is not counted in the totals: its VAT rate is null
 * and its VAT zero. The same holds for every line when the seller is not a
 * VAT payer.
 *
 * $discountGross is what order discounts take off the line; the line total
 * and its VAT stay as they are, because a discount is accounted for on its
 * own (per VAT rate), as on the invoice.
 */
final readonly class CartLine
{
    /**
     * @param array{min: int, price: int}|null $nextTier the next cheaper quantity price
     */
    public function __construct(
        public int $itemId,
        public ?int $variantId,
        public int $productId,
        public string $sku,
        public string $name,
        public ?string $variantLabel,
        public int $quantity,
        public int $unitPriceGross,
        public int $lineTotalGross,
        public ?string $vatRate,
        public int $lineVat,
        public int $weightGrams,
        public int $maxQuantity,
        public ?LineIssue $issue = null,
        public ?int $inquiryId = null,
        public int $discountGross = 0,
        // Quantity prices: the price without one, and the next cheaper tier
        public int $basePriceGross = 0,
        public ?array $nextTier = null,
        // Made to order: ships within the lead time (working days)
        public bool $madeToOrder = false,
        public ?int $leadTimeDays = null,
        // What the line is personalised with (e.g. a text to print), verbatim
        public ?string $personalization = null,
    ) {
    }

    /**
     * Whether a quantity price applies to this line.
     */
    public function hasTierPrice(): bool
    {
        return $this->basePriceGross > $this->unitPriceGross;
    }

    /**
     * The same line with the discount taken off it.
     */
    public function withDiscount(int $discountGross): self
    {
        return new self(
            $this->itemId,
            $this->variantId,
            $this->productId,
            $this->sku,
            $this->name,
            $this->variantLabel,
            $this->quantity,
            $this->unitPriceGross,
            $this->lineTotalGross,
            $this->vatRate,
            $this->lineVat,
            $this->weightGrams,
            $this->maxQuantity,
            $this->issue,
            $this->inquiryId,
            $discountGross,
            $this->basePriceGross,
            $this->nextTier,
            $this->madeToOrder,
            $this->leadTimeDays,
            $this->personalization,
        );
    }

    /**
     * A made-to-measure quote line: its quantity is fixed by the quote.
     */
    public function isInquiry(): bool
    {
        return $this->inquiryId !== null;
    }

    /**
     * "Made to order – ships within 10 working days" for a made-to-order
     * line, else null.
     */
    public function availabilityNote(): ?string
    {
        return $this->madeToOrder ? Availability::madeToOrderNote($this->leadTimeDays) : null;
    }

    public function isAvailable(): bool
    {
        return ! $this->issue instanceof LineIssue;
    }

    /**
     * The warning to show for an unavailable line, or null.
     */
    public function issueMessage(): ?string
    {
        return $this->issue?->message($this->maxQuantity);
    }
}
