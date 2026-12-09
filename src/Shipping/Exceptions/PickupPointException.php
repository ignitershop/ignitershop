<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Exceptions;

use RuntimeException;

/**
 * A chosen pickup point cannot be used. The message is for the customer.
 */
class PickupPointException extends RuntimeException
{
    public static function invalid(): self
    {
        return new self(lang('Shipping.pickupPoint.invalid'));
    }

    public static function country(): self
    {
        return new self(lang('Shipping.pickupPoint.country'));
    }
}
