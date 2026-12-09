<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Contracts;

/**
 * Derives the payment reference of an order: what the customer quotes with
 * a bank transfer and what a gateway sends back, so the shop can match the
 * money to the order. Banking habits differ by country (length, digits
 * only, a check digit), so the class is named in
 * `Payments::$reference` and a country pack may replace it.
 */
interface PaymentReferenceInterface
{
    /**
     * The reference for an order number. The same number always gives the
     * same reference.
     */
    public function for(string $orderNumber): string;
}
