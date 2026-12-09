<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Exceptions;

use RuntimeException;

/**
 * A discount applied to the cart can no longer be used for the order,
 * e.g. its usage limit was reached meanwhile. The message is translated.
 */
class DiscountUnavailableException extends RuntimeException
{
}
