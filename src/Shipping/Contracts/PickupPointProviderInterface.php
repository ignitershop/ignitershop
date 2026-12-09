<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Contracts;

use IgniterShop\Shipping\Data\CartSummary;
use IgniterShop\Shipping\Data\PickupPoint;
use IgniterShop\Shipping\Entities\ShippingMethod;
use IgniterShop\Shipping\Exceptions\PickupPointException;

/**
 * A carrier whose customers pick a pickup point (a parcel shop or a box)
 * at checkout. Checkout shows picker() under a chosen method whose driver
 * is a PickupPointDriverInterface of this carrier. The picker posts the
 * chosen point as `pickup[<field>]` strings to the URL it is given
 * (`checkout/pickup-point`, with the checkout form's CSRF token) and swaps
 * the closest `[data-pickup-point-picker]` element with the answer. The
 * point is stored on the cart only after validatePoint() accepted it.
 */
interface PickupPointProviderInterface extends CarrierInterface
{
    /**
     * Origins the picker needs in the Content-Security-Policy, by
     * directive of Config\ContentSecurityPolicy: `scriptSrc`,
     * `connectSrc`, `frameSrc`, `imageSrc`, `styleSrc`. They are collected
     * from every registered carrier into the global policy, because a
     * boosted navigation into the checkout keeps the policy of the first
     * page.
     *
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array;

    /**
     * Scripts of the picker, as paths under public/assets (for example
     * "js/carrier-picker.js"), added to the storefront bundle. They
     * register Alpine components (CSP build) on `alpine:init`.
     *
     * @return list<string>
     */
    public function scripts(): array;

    /**
     * The picker for the checkout: a control that opens the carrier's map
     * and posts the chosen point to $postUrl. The checkout shows the
     * chosen point and the errors around it.
     */
    public function picker(ShippingMethod $method, CartSummary $cart, ?PickupPoint $point, string $postUrl, string $locale): string;

    /**
     * Checks the posted fields (and, where the carrier can, the point with
     * the carrier) and returns the point to store. What the carrier says
     * about the point wins over what the browser sent.
     *
     * @param array<string, string> $input the posted `pickup[…]` fields as trimmed strings
     *
     * @throws PickupPointException with a message for the customer
     */
    public function validatePoint(ShippingMethod $method, array $input, CartSummary $cart, string $locale): PickupPoint;
}
