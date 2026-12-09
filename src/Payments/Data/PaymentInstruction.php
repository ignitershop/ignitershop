<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

/**
 * Result of starting a payment: either send the customer to a gateway
 * (`redirect`) or show them how to pay (`offline`).
 */
final readonly class PaymentInstruction
{
    public const string TYPE_REDIRECT = 'redirect';
    public const string TYPE_OFFLINE  = 'offline';

    /**
     * @param array<string, int|string> $details           offline payment details (iban, reference, amount_gross, …)
     * @param string|null               $messageKey        language key of the text shown to the customer
     * @param string|null               $providerReference gateway transaction id, null for offline methods
     */
    private function __construct(
        public string $type,
        public ?string $redirectUrl,
        public array $details,
        public ?string $messageKey,
        public ?string $providerReference,
    ) {
    }

    public static function redirect(string $url, ?string $providerReference = null): self
    {
        return new self(self::TYPE_REDIRECT, $url, [], null, $providerReference);
    }

    /**
     * @param array<string, int|string> $details
     */
    public static function offline(string $messageKey, array $details = []): self
    {
        return new self(self::TYPE_OFFLINE, null, $details, $messageKey, null);
    }

    public function isRedirect(): bool
    {
        return $this->type === self::TYPE_REDIRECT;
    }
}
