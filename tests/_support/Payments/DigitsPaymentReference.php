<?php

declare(strict_types=1);

namespace Tests\Support\Payments;

use IgniterShop\Payments\Contracts\PaymentReferenceInterface;

/**
 * A payment reference strategy for tests: only the digits of the order
 * number, as banks that take numeric references want it.
 */
final class DigitsPaymentReference implements PaymentReferenceInterface
{
    public function for(string $orderNumber): string
    {
        return (string) preg_replace('/\D/', '', $orderNumber);
    }
}
