<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

/**
 * A payment created at an online gateway: where to send the customer and
 * the gateway's id of the payment.
 */
final readonly class GatewayPayment
{
    /**
     * @param string $externalId  the gateway's transaction id
     * @param string $redirectUrl the gateway page the customer pays on (https)
     * @param string $reference   our reference sent along (the variable symbol)
     * @param int    $amount      in minor units (cents)
     */
    public function __construct(
        public string $externalId,
        public string $redirectUrl,
        public string $reference,
        public int $amount,
        public string $currency,
    ) {
    }
}
