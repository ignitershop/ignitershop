<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Exceptions;

use RuntimeException;

/**
 * A request, quote or acceptance was refused. getErrors() holds translated
 * messages per field.
 */
class InquiryException extends RuntimeException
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
        return static::withErrors([$field => lang('Inquiries.errors.' . $key, $args)]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
