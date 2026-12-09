<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Exceptions;

use RuntimeException;

/**
 * A withdrawal or complaint could not be submitted or changed. getErrors()
 * holds translated messages per field.
 */
class ReturnsException extends RuntimeException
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

    public static function forKey(string $field, string $key): static
    {
        return static::withErrors([$field => lang('Returns.errors.' . $key)]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
