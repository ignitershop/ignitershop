<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use IgniterShop\Inquiries\Config\Inquiries as InquiriesConfig;
use IgniterShop\Inquiries\Contracts\InquiryTypeInterface;
use IgniterShop\Inquiries\Drivers\UnknownInquiryType;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * The registered request types (`Inquiries::$types`), by key. What
 * `service('inquiryTypes')` returns.
 */
class InquiryTypeRegistry
{
    /**
     * @var array<string, InquiryTypeInterface> in the order registered
     */
    private array $types = [];

    public function __construct(?InquiriesConfig $config = null)
    {
        $config ??= config(InquiriesConfig::class);

        foreach ($config->types as $class) {
            $type = class_exists($class) ? new $class() : null;

            if (! $type instanceof InquiryTypeInterface) {
                throw new UnexpectedValueException(sprintf('Inquiries::$types: %s must be a class implementing %s.', $class, InquiryTypeInterface::class));
            }

            if (preg_match('/\A[a-z0-9_]{1,20}\z/', $type->key()) !== 1) {
                throw new UnexpectedValueException(sprintf('Inquiries::$types: the key "%s" of %s must be 1–20 characters a-z, 0-9 or _.', $type->key(), $class));
            }

            $this->types[$type->key()] = $type;
        }
    }

    /**
     * @return array<string, InquiryTypeInterface>
     */
    public function all(): array
    {
        return $this->types;
    }

    public function has(string $key): bool
    {
        return isset($this->types[$key]);
    }

    /**
     * A registered type, for a new request.
     *
     * @throws InvalidArgumentException when it is not registered
     */
    public function get(string $key): InquiryTypeInterface
    {
        return $this->types[$key] ?? throw new InvalidArgumentException(sprintf('The inquiry type "%s" is not registered.', $key));
    }

    /**
     * The type of a stored request: the registered one, else a neutral
     * stand-in (UnknownInquiryType).
     */
    public function find(string $key): InquiryTypeInterface
    {
        return $this->types[$key] ?? new UnknownInquiryType($key);
    }
}
