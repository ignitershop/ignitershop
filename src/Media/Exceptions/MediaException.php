<?php

declare(strict_types=1);

namespace IgniterShop\Media\Exceptions;

use RuntimeException;

/**
 * A file was refused or could not be stored. The message is meant for the
 * person who sent it (translated); getErrors() has it keyed by field.
 */
class MediaException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    /**
     * @param list<int|string> $args
     */
    public static function refused(string $reason, array $args = []): self
    {
        return new self(['file' => lang('Media.errors.' . $reason, $args)]);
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
