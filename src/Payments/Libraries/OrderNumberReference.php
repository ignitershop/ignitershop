<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Libraries;

use IgniterShop\Payments\Contracts\PaymentReferenceInterface;

/**
 * The default: the order number as it is.
 */
class OrderNumberReference implements PaymentReferenceInterface
{
    public function for(string $orderNumber): string
    {
        return trim($orderNumber);
    }
}
