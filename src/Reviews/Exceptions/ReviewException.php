<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Exceptions;

use RuntimeException;

/**
 * A review could not be written or changed. getErrors() holds translated
 * messages per field.
 */
class ReviewException extends RuntimeException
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
     * @param list<int|string> $args
     */
    public static function forKey(string $field, string $key, array $args = []): static
    {
        return static::withErrors([$field => lang('Reviews.errors.' . $key, $args)]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
