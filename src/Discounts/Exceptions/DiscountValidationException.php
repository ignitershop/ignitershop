<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Exceptions;

use RuntimeException;

/**
 * Invalid discount input; translated messages per field.
 */
class DiscountValidationException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    final public function __construct(private readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    /**
     * @param array<string, string> $errors
     */
    public static function withErrors(array $errors): static
    {
        return new static($errors);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
