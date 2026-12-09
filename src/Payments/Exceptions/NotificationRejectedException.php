<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Exceptions;

use RuntimeException;

/**
 * A notification that did not prove it came from the gateway (sender
 * address, credentials, malformed body). Nothing may change because of it.
 */
class NotificationRejectedException extends RuntimeException
{
}
