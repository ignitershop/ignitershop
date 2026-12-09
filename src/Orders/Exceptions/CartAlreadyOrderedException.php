<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Exceptions;

use RuntimeException;

/**
 * The cart was already turned into an order, e.g. by a double submit.
 * The caller shows that order instead of placing another one.
 */
class CartAlreadyOrderedException extends RuntimeException
{
    public function __construct(public readonly int $orderId)
    {
        parent::__construct(sprintf('The cart already belongs to order %d.', $orderId));
    }
}
