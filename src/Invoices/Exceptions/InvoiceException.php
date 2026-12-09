<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Exceptions;

use RuntimeException;

/**
 * An invoice cannot be issued or changed. The message is translated, so a
 * controller can show it as it is.
 */
class InvoiceException extends RuntimeException
{
    public static function forCancelledOrder(string $orderNumber): self
    {
        return new self(lang('Invoices.errors.cancelledOrder', [$orderNumber]));
    }

    public static function forNotAnInvoice(string $number): self
    {
        return new self(lang('Invoices.errors.notAnInvoice', [$number]));
    }

    public static function forImmutable(): self
    {
        return new self(lang('Invoices.errors.immutable'));
    }

    public static function forTotals(string $orderNumber): self
    {
        return new self(lang('Invoices.errors.totals', [$orderNumber]));
    }

    public static function forNotVatPayer(string $number): self
    {
        return new self(lang('Invoices.errors.notVatPayer', [$number]));
    }

    /**
     * @param array<string, string> $errors
     */
    public static function withErrors(array $errors): self
    {
        return new self(implode(' ', $errors));
    }
}
