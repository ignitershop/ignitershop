<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Data;

/**
 * A notification as it reached the shop, before anything is trusted:
 * the sender's IP address, the raw body and its content type.
 */
final readonly class GatewayNotification
{
    public function __construct(
        public string $ipAddress,
        public string $body,
        public string $contentType = '',
    ) {
    }
}
