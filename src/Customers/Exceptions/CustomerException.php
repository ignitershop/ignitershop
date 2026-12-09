<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Exceptions;

use RuntimeException;

class CustomerException extends RuntimeException
{
    /**
     * Validation errors by field, when the exception is about invalid data.
     *
     * @var array<string, string>
     */
    private array $errors = [];

    public static function forCustomerNotFound(int $customerId): self
    {
        return new self(lang('Customers.exceptions.customerNotFound', [$customerId]));
    }

    public static function forAddressNotFound(int $addressId, int $customerId): self
    {
        return new self(lang('Customers.exceptions.addressNotFound', [$addressId, $customerId]));
    }

    public static function forAnonymised(int $customerId): self
    {
        return new self(lang('Customers.exceptions.anonymised', [$customerId]));
    }

    public static function forInvalidType(string $type): self
    {
        return new self(lang('Customers.exceptions.invalidType', [$type]));
    }

    /**
     * @param array<string, string> $errors
     */
    public static function forInvalidData(array $errors): self
    {
        $exception         = new self(lang('Customers.exceptions.invalidData'));
        $exception->errors = $errors;

        return $exception;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
