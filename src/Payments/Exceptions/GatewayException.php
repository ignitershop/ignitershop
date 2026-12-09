<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Exceptions;

use RuntimeException;

/**
 * The gateway could not be reached or refused a request. The message is
 * for the log and never contains credentials.
 */
class GatewayException extends RuntimeException
{
}
