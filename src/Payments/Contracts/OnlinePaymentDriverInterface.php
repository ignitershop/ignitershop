<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Contracts;

use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Payments\Data\GatewayPayment;
use IgniterShop\Payments\Data\GatewayPaymentStatus;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\GatewayOutcomeUnknownException;
use IgniterShop\Payments\Exceptions\NotificationRejectedException;

/**
 * A payment driver backed by an online gateway (cards, bank buttons).
 *
 * start() stays offline and makes no request: it runs while the order is
 * placed, inside the placing transaction. The gateway payment is created
 * afterwards with createPayment(), and again for every new attempt.
 *
 * The shop never trusts what a notification or a return URL says. A
 * notification only names a transaction (verifyNotification()); its state
 * always comes from fetchStatus(). Amounts are in minor units (cents).
 */
interface OnlinePaymentDriverInterface extends PaymentDriverInterface
{
    /**
     * Whether the driver has the credentials it needs; an unconfigured
     * gateway is not offered at checkout.
     */
    public function isConfigured(): bool;

    /**
     * Creates a payment at the gateway for the order in the context.
     *
     * @throws GatewayException
     */
    public function createPayment(PaymentMethod $method, PaymentContext $context): GatewayPayment;

    /**
     * Checks that the notification comes from the gateway and returns the
     * id of the transaction it is about.
     *
     * @throws NotificationRejectedException
     */
    public function verifyNotification(GatewayNotification $notification): string;

    /**
     * The authoritative state of a transaction, asked from the gateway.
     *
     * @throws GatewayException
     */
    public function fetchStatus(string $externalId): GatewayPaymentStatus;

    /**
     * Returns an amount (all or part of a paid transaction) to the payer.
     *
     * Throw GatewayOutcomeUnknownException when the gateway may have
     * carried out the refund anyway (timeout, connection lost, server
     * error): the shop then keeps the amount reserved until staff check
     * the gateway, instead of letting it be refunded twice.
     *
     * @param string $reference our reference of the refund, for the gateway's records
     *
     * @throws GatewayException               when the gateway refuses
     * @throws GatewayOutcomeUnknownException when the result is not known
     */
    public function refund(string $externalId, int $amount, string $currency, string $reference): void;
}
