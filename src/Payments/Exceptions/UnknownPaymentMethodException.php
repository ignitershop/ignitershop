<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Exceptions;

use RuntimeException;

class UnknownPaymentMethodException extends RuntimeException
{
    public static function forCode(string $code): self
    {
        return new self(lang('Payments.unknownMethod', [$code]));
    }
}
