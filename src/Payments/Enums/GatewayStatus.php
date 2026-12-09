<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Enums;

/**
 * State of a payment at an online gateway, as the gateway reports it.
 * Drivers map their provider's own values onto these.
 */
enum GatewayStatus: string
{
    case Pending    = 'pending';
    case Authorized = 'authorized';
    case Paid       = 'paid';
    case Cancelled  = 'cancelled';
}
