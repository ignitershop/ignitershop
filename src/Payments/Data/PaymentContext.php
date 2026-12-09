<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

use InvalidArgumentException;

/**
 * What a payment driver needs to start a payment for a placed order.
 * Built by the Orders/Checkout domain; amounts are gross cents.
 */
final readonly class PaymentContext
{
    /**
     * The order's language, for the gateway's pages and e-mails.
     */
    public string $locale;

    /**
     * @param string      $orderPublicId ULID of the order, safe for URLs
     * @param string      $orderNumber   human order number, e.g. 2026000123 (also the variable symbol)
     * @param int         $amountGross   total to pay in gross cents
     * @param string|null $returnUrl     where an online gateway sends the customer back
     * @param string|null $notifyUrl     webhook URL for an online gateway
     * @param string      $fullName      the payer's name (billing name), for gateways that require it
     * @param string|null $countryCode   ISO 3166-1 alpha-2 country of the billing address
     * @param string|null $locale        the order's language; null: the shop's default
     * @param string|null $currency      ISO 4217 code the order was placed in; a gateway refuses one it is not set up for
     */
    public function __construct(
        public string $orderPublicId,
        public string $orderNumber,
        public int $amountGross,
        public string $email,
        ?string $locale = null,
        public ?string $returnUrl = null,
        public ?string $notifyUrl = null,
        public string $fullName = '',
        public ?string $countryCode = null,
        public ?string $currency = null,
    ) {
        $this->locale = $locale ?? config('App')->defaultLocale;

        if ($amountGross < 0) {
            throw new InvalidArgumentException('Payment amount must not be negative.');
        }

        if ($orderNumber === '' || $orderPublicId === '') {
            throw new InvalidArgumentException('Payment context needs an order number and public id.');
        }
    }
}
