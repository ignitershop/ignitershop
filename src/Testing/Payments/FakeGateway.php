<?php

declare(strict_types=1);

namespace IgniterShop\Testing\Payments;

use IgniterShop\Payments\Contracts\OnlinePaymentDriverInterface;
use IgniterShop\Payments\Data\GatewayNotification;
use IgniterShop\Payments\Data\GatewayPayment;
use IgniterShop\Payments\Data\GatewayPaymentStatus;
use IgniterShop\Payments\Data\PaymentContext;
use IgniterShop\Payments\Data\PaymentInstruction;
use IgniterShop\Payments\Entities\PaymentMethod;
use IgniterShop\Payments\Enums\GatewayStatus;
use IgniterShop\Payments\Exceptions\GatewayException;
use IgniterShop\Payments\Exceptions\NotificationRejectedException;
use IgniterShop\Payments\Libraries\PaymentReference;

/**
 * An online payment driver for tests that talks to no gateway: it records
 * what it would send in FakeGatewayApi and answers with what a test queued
 * there. It behaves like a real gateway driver: a notification is accepted
 * only from FakeGatewayApi::$allowedIp with the right secret, and it only
 * names the transaction, whose state is then fetched.
 *
 * Registered and switched on by OnlineGatewayFixtures; without a
 * FakeGatewayApi it is not configured.
 */
class FakeGateway implements OnlinePaymentDriverInterface
{
    public const string CODE = 'fake_gateway';

    /**
     * The payment instruction. Not a language key, so lang() shows it as
     * it is.
     */
    public const string INSTRUCTIONS = 'You pay the order total online on the fake gateway.';

    /**
     * The gateway the driver talks to, set by OnlineGatewayFixtures.
     */
    public static ?FakeGatewayApi $api = null;

    public function label(): string
    {
        return 'Fake gateway';
    }

    public function start(PaymentMethod $method, PaymentContext $context): PaymentInstruction
    {
        return PaymentInstruction::offline(self::INSTRUCTIONS, ['amount_gross' => $context->amountGross]);
    }

    public function feeGross(PaymentMethod $method): int
    {
        return $method->feeGross();
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function requiresPrepayment(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function isConfigured(): bool
    {
        return self::$api instanceof FakeGatewayApi;
    }

    public function createPayment(PaymentMethod $method, PaymentContext $context): GatewayPayment
    {
        $api       = $this->api();
        $reference = PaymentReference::for($context->orderNumber);

        if ($context->currency !== null && strtoupper($context->currency) !== $api->currency) {
            throw new GatewayException('The fake gateway is set up for ' . $api->currency . ', not ' . $context->currency . '.');
        }

        $answer = $api->call('create', [
            'price'    => $context->amountGross,
            'curr'     => $api->currency,
            'refId'    => $reference,
            'email'    => $context->email,
            'url_paid' => $context->returnUrl,
        ]);
        $transId  = self::text($answer, 'transId');
        $redirect = self::text($answer, 'redirect');

        if ($transId === '' || ! str_starts_with($redirect, 'https://')) {
            throw new GatewayException('The fake gateway created a payment without a transaction id or an https redirect.');
        }

        return new GatewayPayment($transId, $redirect, $reference, $context->amountGross, $api->currency);
    }

    public function verifyNotification(GatewayNotification $notification): string
    {
        $api = self::$api;

        if (! $api instanceof FakeGatewayApi) {
            throw new NotificationRejectedException('The fake gateway is not configured.');
        }

        if ($notification->ipAddress !== $api->allowedIp) {
            throw new NotificationRejectedException('Notification from an address outside the allow-list.');
        }

        $fields = json_decode($notification->body, true);
        $fields = is_array($fields) ? $fields : [];

        if (! hash_equals($api->secret, self::text($fields, 'secret'))) {
            throw new NotificationRejectedException('Notification with a wrong secret.');
        }

        $transId = self::text($fields, 'transId');

        if ($transId === '') {
            throw new NotificationRejectedException('Notification without a transaction id.');
        }

        return $transId;
    }

    public function fetchStatus(string $externalId): GatewayPaymentStatus
    {
        $answer = $this->api()->call('status', ['transId' => $externalId]);
        $raw    = strtoupper(self::text($answer, 'status'));
        $status = GatewayStatus::tryFrom(strtolower($raw));
        $price  = self::text($answer, 'price');

        if ($status === null || ! ctype_digit($price) || self::text($answer, 'transId') !== $externalId) {
            throw new GatewayException('The fake gateway returned an unusable status.');
        }

        $method = self::text($answer, 'method');

        return new GatewayPaymentStatus(
            externalId: $externalId,
            status: $status,
            rawStatus: $raw,
            amount: (int) $price,
            currency: strtoupper(self::text($answer, 'curr')),
            reference: self::text($answer, 'refId'),
            method: $method !== '' ? $method : null,
        );
    }

    public function refund(string $externalId, int $amount, string $currency, string $reference): void
    {
        $answer = $this->api()->call('refund', ['transId' => $externalId, 'amount' => $amount, 'refId' => $reference]);

        if (self::text($answer, 'code') !== '0') {
            throw new GatewayException('The fake gateway refused the refund.');
        }
    }

    private function api(): FakeGatewayApi
    {
        if (! self::$api instanceof FakeGatewayApi) {
            throw new GatewayException('The fake gateway is not configured.');
        }

        return self::$api;
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function text(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
