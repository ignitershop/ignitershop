<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

use InvalidArgumentException;

/**
 * Read-only view of a cart that shipping drivers price against.
 * Built by the Cart domain; amounts are gross cents.
 */
final readonly class CartSummary
{
    /**
     * @param int         $subtotalGross gross cents of all lines, before shipping and payment fee
     * @param string|null $countryCode   ISO 3166-1 alpha-2 in upper case, null while the address is unknown
     */
    public function __construct(
        public int $subtotalGross,
        public int $weightGrams,
        public int $itemCount,
        public ?string $countryCode = null,
    ) {
        if ($subtotalGross < 0 || $weightGrams < 0 || $itemCount < 0) {
            throw new InvalidArgumentException('Cart summary values must not be negative.');
        }

        if ($countryCode !== null && preg_match('/^[A-Z]{2}$/', $countryCode) !== 1) {
            throw new InvalidArgumentException('Country code must be ISO 3166-1 alpha-2 in upper case.');
        }
    }
}
