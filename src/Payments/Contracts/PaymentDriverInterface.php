<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Contracts;

use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Entities\PaymentMethod;

/**
 * A payment driver starts a payment for an order. Drivers are registered
 * by code in `Config\Payments::$drivers` (code => class); the `driver`
 * column of `payment_methods` stores that code, never the class name, so a
 * driver class can move without touching any shop's data. Give the driver
 * a `CODE` constant: lowercase letters, digits, "_" and "-", at most 50
 * characters, stable for good. Drivers must have a constructor without
 * required arguments and must not call out in it.
 *
 * Online gateways implement OnlinePaymentDriverInterface, which adds
 * creating the gateway payment, verified notifications, the status
 * fetch and refunds.
 */
interface PaymentDriverInterface
{
    /**
     * The name in the admin (already translated).
     */
    public function label(): string;

    public function start(PaymentMethod $method, PaymentContext $context): PaymentInstruction;

    /**
     * Fee added to the order in gross cents.
     */
    public function feeGross(PaymentMethod $method): int;

    /**
     * Whether the customer pays through an online gateway.
     */
    public function isOnline(): bool;

    public function supportsRefund(): bool;

    /**
     * Whether the customer pays before the goods are sent (bank transfer,
     * online gateways). An order with such a method that stays unpaid is
     * cancelled after `Orders::$unpaidOrderLifetime`; return false when the
     * money is collected later (cash on delivery, invoice).
     */
    public function requiresPrepayment(): bool;
}
