<?php

declare(strict_types=1);

namespace Tests\Support\Customers;

use IgniterShop\Customers\Contracts\BusinessIdFormatInterface;
use IgniterShop\Customers\Enums\BusinessIdType;

/**
 * A made-up country format for tests: every identifier is exactly five
 * digits.
 */
final class DigitsBusinessIdFormat implements BusinessIdFormatInterface
{
    public function isValid(BusinessIdType $type, string $value): bool
    {
        return preg_match('/\A\d{5}\z/', $value) === 1;
    }

    public function pattern(BusinessIdType $type): string
    {
        return '\d{5}';
    }

    public function example(BusinessIdType $type): string
    {
        return '12345';
    }

    public function message(BusinessIdType $type): string
    {
        return 'Five digits: ' . $type->value;
    }
}
