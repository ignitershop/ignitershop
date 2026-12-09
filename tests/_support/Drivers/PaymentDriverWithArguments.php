<?php

declare(strict_types=1);

namespace Tests\Support\Drivers;

use IgniterShop\Payments\Drivers\CashOnDelivery;

/**
 * Implements the interface, but cannot be built without arguments.
 */
final class PaymentDriverWithArguments extends CashOnDelivery
{
    public function __construct(public string $required)
    {
    }
}
