<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Data;

/**
 * One discount applied to a cart: the gross cents it takes off each line
 * (by cart item id) and off shipping. Name and code are what the customer
 * sees and what the order keeps.
 */
final readonly class AppliedDiscount
{
    /**
     * @param int|null        $id            the provider's id of the rule, null for one without
     * @param string          $type          e.g. `percentage`, `fixed_amount`, `free_shipping`
     * @param array<int, int> $lineAmounts   cart item id => gross cents taken off that line
     * @param int             $shippingGross gross cents taken off shipping
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public ?string $code,
        public string $type,
        public array $lineAmounts = [],
        public int $shippingGross = 0,
    ) {
    }

    /**
     * Gross cents taken off the goods.
     */
    public function goodsGross(): int
    {
        return array_sum($this->lineAmounts);
    }

    /**
     * Everything the discount saves: goods and shipping.
     */
    public function valueGross(): int
    {
        return $this->goodsGross() + $this->shippingGross;
    }
}
