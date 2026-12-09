<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

use IgniterShop\Payments\Enums\GatewayStatus;

/**
 * The state of a payment fetched from the gateway itself (never taken
 * from a notification or a return URL).
 */
final readonly class GatewayPaymentStatus
{
    /**
     * @param string      $externalId the gateway's transaction id
     * @param string      $rawStatus  the provider's own status value
     * @param int         $amount     in minor units (cents)
     * @param string      $reference  our reference the payment was created with
     * @param string|null $method     the payment instrument used (card, bank button, …), when known
     * @param bool        $test       whether it is a test payment
     */
    public function __construct(
        public string $externalId,
        public GatewayStatus $status,
        public string $rawStatus,
        public int $amount,
        public string $currency,
        public string $reference,
        public ?string $method = null,
        public bool $test = false,
    ) {
    }
}
