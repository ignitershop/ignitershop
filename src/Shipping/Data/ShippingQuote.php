<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

/**
 * An available shipping method with its price for a given cart.
 */
final readonly class ShippingQuote
{
    /**
     * @param int|null    $freeFromGross subtotal from which the method is free, null when it has no threshold
     * @param string|null $carrier       code of the carrier that moves the parcels, null for none (personal pickup)
     * @param bool        $pickupPoint   whether the customer picks a pickup point of the carrier
     */
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        public int $priceGross,
        public bool $requiresAddress,
        public ?int $freeFromGross = null,
        public ?string $carrier = null,
        public bool $pickupPoint = false,
    ) {
    }

    public function isFree(): bool
    {
        return $this->priceGross === 0;
    }

    /**
     * Whether the customer must choose a pickup point for this method.
     */
    public function requiresPickupPoint(): bool
    {
        return $this->pickupPoint && $this->carrier !== null;
    }
}
