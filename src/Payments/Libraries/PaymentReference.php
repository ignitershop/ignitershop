<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use IgniterShop\Payments\Config\Payments;
use IgniterShop\Payments\Contracts\PaymentReferenceInterface;
use InvalidArgumentException;

/**
 * The payment reference of an order, from the strategy named in
 * `Payments::$reference`.
 */
final class PaymentReference
{
    /**
     * @throws InvalidArgumentException when the configured class is not a payment reference strategy
     */
    public static function for(string $orderNumber, ?Payments $config = null): string
    {
        $class = ($config ?? config(Payments::class))->reference;

        if (! is_a($class, PaymentReferenceInterface::class, true)) {
            throw new InvalidArgumentException($class . ' does not implement ' . PaymentReferenceInterface::class . '.');
        }

        return (new $class())->for($orderNumber);
    }
}
