<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

/**
 * What one shipping method charges for one destination country, as far as
 * it can be said without a cart: a flat price, free from a gross order
 * value. See ShippingService::fixedRates().
 */
final readonly class FixedRate
{
    /**
     * @param string   $countryCode   ISO 3166-1 alpha-2, upper case
     * @param int      $priceGross    gross cents
     * @param int|null $freeFromGross order value (gross cents) from which it is free, null for never
     */
    public function __construct(
        public string $countryCode,
        public int $priceGross,
        public ?int $freeFromGross = null,
    ) {
    }

    /**
     * What an order of this gross value pays.
     */
    public function forOrderValue(int $valueGross): int
    {
        return $this->freeFromGross !== null && $valueGross >= $this->freeFromGross ? 0 : $this->priceGross;
    }
}
