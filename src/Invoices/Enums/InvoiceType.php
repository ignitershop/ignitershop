<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Enums;

/**
 * An invoice, or a credit note (dobropis) that reverses one in full.
 */
enum InvoiceType: string
{
    case Invoice    = 'invoice';
    case CreditNote = 'credit_note';

    /**
     * UNTDID 1001 document type code used by EN 16931.
     */
    public function typeCode(): string
    {
        return match ($this) {
            self::Invoice    => '380',
            self::CreditNote => '381',
        };
    }

    /**
     * Name of the number series in `sequences`.
     */
    public function sequence(): string
    {
        return match ($this) {
            self::Invoice    => 'invoices',
            self::CreditNote => 'credit_notes',
        };
    }

    public function label(?string $locale = null): string
    {
        return lang('Invoices.type.' . $this->value, [], $locale);
    }
}
