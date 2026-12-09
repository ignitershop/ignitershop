<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Enums;

/**
 * Delivery state of the structured e-invoice (Peppol). An invoice that
 * needs none stays not_required; one that does starts pending and moves
 * on once a transport hands it to an access point.
 */
enum EInvoiceStatus: string
{
    case NotRequired = 'not_required';
    case Pending     = 'pending';
    case Sent        = 'sent';
    case Accepted    = 'accepted';
    case Rejected    = 'rejected';

    public function label(?string $locale = null): string
    {
        return lang('Invoices.einvoiceStatus.' . $this->value, [], $locale);
    }
}
