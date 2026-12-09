<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Data;

use IgniterShop\Shipping\Entities\ShippingMethod;

/**
 * Everything a carrier needs to create the shipment of an order, built by
 * the Orders domain from the order's snapshot, so carriers never read
 * orders themselves.
 *
 * Addresses are the order's address arrays (name, company, street, city,
 * zip, country_code, phone, …). Amounts are in minor units of the shop's
 * currency.
 */
final readonly class ShipmentRequest
{
    /**
     * @param array<string, string>                     $billingAddress
     * @param array<string, string>|null                $shippingAddress null for a pickup point or personal pickup
     * @param list<array{weight_g: int, quantity: int}> $items           weight_g 0 when the item has none
     * @param string|null                               $trackingNumber  typed by the staff (CarrierFeature::ManualTrackingNumber)
     */
    public function __construct(
        public ShippingMethod $method,
        public int $orderId,
        public string $orderNumber,
        public string $locale,
        public string $email,
        public ?string $phone,
        public array $billingAddress,
        public ?array $shippingAddress,
        public ?PickupPoint $pickupPoint,
        public int $totalGross,
        public bool $isPaid,
        public string $paymentMethodCode,
        public array $items,
        public ?string $trackingNumber = null,
    ) {
    }

    /**
     * Who receives the parcel: the shipping address for delivery to an
     * address, else the billing contact (pickup point).
     *
     * @return array<string, string>
     */
    public function recipient(): array
    {
        return $this->pickupPoint === null && $this->shippingAddress !== null ? $this->shippingAddress : $this->billingAddress;
    }

    /**
     * Total weight in grams: each item's weight times its quantity, an
     * item without a weight at the given default per piece; at least 1.
     */
    public function weightGrams(int $defaultPerPiece): int
    {
        $total = 0;

        foreach ($this->items as $item) {
            $total += ($item['weight_g'] > 0 ? $item['weight_g'] : $defaultPerPiece) * $item['quantity'];
        }

        return max(1, $total);
    }
}
