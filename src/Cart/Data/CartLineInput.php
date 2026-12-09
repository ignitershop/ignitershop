<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

use IgniterShop\Cart\Enums\LineIssue;
use IgniterShop\Cart\Libraries\StockPolicy;

/**
 * A cart item joined with the live catalog data CartCalculator prices it
 * with. Amounts are gross cents.
 *
 * A made-to-measure quote line has no variant (variantId null) and carries
 * its inquiry id; its price comes from the quote, never from the cart.
 */
final readonly class CartLineInput
{
    /**
     * @param bool                             $purchasable false when the product is not active or the variant was removed,
     *                                                      or the quote can no longer be ordered
     * @param array{min: int, price: int}|null $nextTier    the next cheaper quantity price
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
        public int $weightGrams,
        public int $taxClassId,
        public bool $purchasable = true,
        public bool $trackStock = false,
        public bool $allowBackorder = false,
        public int $stockOnHand = 0,
        public ?int $inquiryId = null,
        public int $basePriceGross = 0,
        public ?array $nextTier = null,
        // Made to order: always purchasable, ships within the lead time
        public bool $madeToOrder = false,
        public ?int $leadTimeDays = null,
        // What the line is personalised with (e.g. a text to print), verbatim
        public ?string $personalization = null,
    ) {
    }

    public function maxQuantity(): int
    {
        return StockPolicy::maxQuantity($this->trackStock, $this->allowBackorder, $this->stockOnHand, $this->madeToOrder);
    }

    /**
     * What keeps the line from being bought, or null when it can be.
     */
    public function issue(): ?LineIssue
    {
        if (! $this->purchasable) {
            return $this->inquiryId !== null ? LineIssue::QuoteUnavailable : LineIssue::Inactive;
        }

        $max = $this->maxQuantity();

        if ($max < 1) {
            return LineIssue::OutOfStock;
        }

        return $this->quantity > $max ? LineIssue::InsufficientStock : null;
    }
}
