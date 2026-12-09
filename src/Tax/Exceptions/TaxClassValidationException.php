<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Exceptions;

use RuntimeException;

/**
 * A change of a tax class or of its rates was refused. The errors are keyed
 * by field, in the shape Model::errors() returns, so a controller can hand
 * them to the form; `class` is for what belongs to no field.
 */
class TaxClassValidationException extends RuntimeException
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
     * @param list<int|string> $args
     */
    public static function forField(string $field, string $key, array $args = []): self
    {
        return new self([$field => lang('Tax.admin.validation.' . $key, $args)]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
