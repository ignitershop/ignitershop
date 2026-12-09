<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Tax\Libraries\VatCalculator;

/**
 * A price as shown: gross cents, with the struck-through price and the
 * Omnibus (EU 2019/2161) lowest prior price when it is a discount. In a
 * section for businesses it also carries the prices without VAT, which are
 * then shown first.
 *
 * @internal
 */
final readonly class PriceTag
{
    /**
     * @param int|null $compareAtGross   only set when higher than the price
     * @param int|null $lowestPriorGross lowest price in the 30 days before the discount; set whenever $compareAtGross is
     */
    public function __construct(
        public int $priceGross,
        public ?int $compareAtGross = null,
        public ?int $lowestPriorGross = null,
        public ?int $priceNet = null,
        public ?int $compareAtNet = null,
        public ?int $lowestPriorNet = null,
    ) {
    }

    /**
     * The same price, also without VAT at the given rate (e.g. "23.00").
     */
    public function withNet(string $rate): self
    {
        $net = static fn (?int $gross): ?int => $gross === null ? null : VatCalculator::netFromGross($gross, $rate);

        return new self($this->priceGross, $this->compareAtGross, $this->lowestPriorGross, $net($this->priceGross), $net($this->compareAtGross), $net($this->lowestPriorGross));
    }

    /**
     * Whether prices without VAT are shown first (a section for businesses).
     */
    public function showsNet(): bool
    {
        return $this->priceNet !== null;
    }

    public function isDiscounted(): bool
    {
        return $this->compareAtGross !== null;
    }
}
