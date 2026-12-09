<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Exceptions;

/**
 * The gateway may or may not have carried out the request: the connection
 * failed or timed out, or the gateway answered with a server error. Unlike
 * a plain GatewayException (the gateway answered "no"), the request must
 * not simply be repeated; its result has to be checked first.
 */
class GatewayOutcomeUnknownException extends GatewayException
{
}
