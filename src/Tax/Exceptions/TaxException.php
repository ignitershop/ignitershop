<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Exceptions;

use RuntimeException;

class TaxException extends RuntimeException
{
    public static function forUnknownClass(int $taxClassId): self
    {
        return new self(lang('Tax.exceptions.unknownClass', [$taxClassId]));
    }

    public static function forNoRateInForce(string $code, string $date): self
    {
        return new self(lang('Tax.exceptions.noRateInForce', [$code, $date]));
    }
}
