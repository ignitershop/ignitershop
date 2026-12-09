<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A carrier refused a call, did not answer or cannot do what was asked.
 * The message is meant for the staff and never contains a credential;
 * getErrors() lists the carrier's per-field messages, e.g.
 * ['addressId' => 'Unknown branch'].
 */
class CarrierException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(string $message, private readonly array $errors = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function forNotConfigured(string $carrier): self
    {
        return new self(lang('Shipping.carriers.notConfigured', [$carrier]));
    }

    public static function forUnsupported(string $carrier): self
    {
        return new self(lang('Shipping.carriers.unsupported', [$carrier]));
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * The message with the carrier's field errors, for the staff.
     */
    public function describe(): string
    {
        if ($this->errors === []) {
            return $this->getMessage();
        }

        $parts = [];

        foreach ($this->errors as $field => $error) {
            $parts[] = $field . ': ' . $error;
        }

        return $this->getMessage() . ' (' . implode('; ', $parts) . ')';
    }
}
