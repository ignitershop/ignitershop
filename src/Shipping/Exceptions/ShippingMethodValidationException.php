<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Exceptions;

use RuntimeException;

/**
 * A shipping method write was refused. The errors are keyed by field, in the shape
 * Model::errors() returns, so a controller can hand them to the form.
 */
class ShippingMethodValidationException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    /**
     * @param array<string, string> $errors
     */
    public static function withErrors(array $errors): self
    {
        return new self($errors);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
