<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Contracts;

/**
 * A payment driver that needs something before it can take payments: the
 * credentials of a gateway, the account of a bank transfer. A method whose
 * driver is not configured is not offered at the cart or the checkout and
 * cannot be started. Drivers that need nothing do not implement it.
 */
interface ConfigurablePaymentDriverInterface extends PaymentDriverInterface
{
    /**
     * Whether the driver has what it needs; an unconfigured one is not offered.
     */
    public function isConfigured(): bool;
}
