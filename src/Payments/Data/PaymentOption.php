<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

/**
 * An active payment method as offered at checkout.
 */
final readonly class PaymentOption
{
    /**
     * @param list<string>|null $allowedShippingCodes shipping methods it can be combined with, null for all
     */
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        public int $feeGross,
        public bool $isOnline,
        public ?array $allowedShippingCodes = null,
    ) {
    }

    /**
     * Whether the method can be combined with the shipping method. Without
     * a chosen shipping method (null) there is nothing to rule it out yet.
     */
    public function allowsShipping(?string $shippingCode): bool
    {
        return $shippingCode === null
            || $this->allowedShippingCodes === null
            || in_array($shippingCode, $this->allowedShippingCodes, true);
    }
}
