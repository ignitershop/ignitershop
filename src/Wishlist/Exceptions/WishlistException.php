<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Exceptions;

use RuntimeException;

/**
 * A wishlist change or an offer was refused. getErrors() holds translated
 * messages per field, ready to show.
 */
class WishlistException extends RuntimeException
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

    public static function forProductUnavailable(): static
    {
        return static::withErrors(['product_id' => lang('Wishlist.errors.productUnavailable')]);
    }

    public static function forFull(int $max): static
    {
        return static::withErrors(['wishlist' => lang('Wishlist.errors.full', [$max])]);
    }

    public static function forGuestsDisabled(): static
    {
        return static::withErrors(['wishlist' => lang('Wishlist.errors.signIn')]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
