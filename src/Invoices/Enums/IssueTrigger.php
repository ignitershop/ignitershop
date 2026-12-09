<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Enums;

/**
 * The order event an invoice is issued on.
 */
enum IssueTrigger: string
{
    /**
     * The payment status changed to paid (prepaid and online methods).
     */
    case Paid = 'paid';

    /**
     * The order status changed to shipped (cash on delivery).
     */
    case Shipped = 'shipped';
}
