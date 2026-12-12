<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Exceptions;

use RuntimeException;

/**
 * An order could not be placed or changed. getErrors() holds translated
 * messages per field, ready to show to the customer or the admin.
 */
class OrderException extends RuntimeException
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

    public static function forEmptyCart(): static
    {
        return static::withErrors(['cart' => lang('Orders.errors.emptyCart')]);
    }

    public static function forUnavailableLines(): static
    {
        return static::withErrors(['cart' => lang('Orders.errors.unavailableLines')]);
    }

    public static function forShippingMethod(): static
    {
        return static::withErrors(['shipping_method_code' => lang('Orders.errors.shippingMethod')]);
    }

    public static function forPaymentMethod(): static
    {
        return static::withErrors(['payment_method_code' => lang('Orders.errors.paymentMethod')]);
    }

    public static function forShippingAddress(): static
    {
        return static::withErrors(['shipping_address' => lang('Orders.errors.shippingAddress')]);
    }

    public static function forPickupPoint(): static
    {
        return static::withErrors(['pickup_point' => lang('Orders.errors.pickupPoint')]);
    }

    public static function forTerms(): static
    {
        return static::withErrors(['terms' => lang('Orders.errors.terms')]);
    }

    public static function forStaffAccount(): static
    {
        return static::withErrors(['cart' => lang('Orders.errors.staffAccount')]);
    }

    public static function forStock(string $name): static
    {
        return static::withErrors(['cart' => lang('Orders.errors.stock', [$name])]);
    }

    public static function forTransition(string $from, string $to): static
    {
        return static::withErrors(['status' => lang('Orders.errors.transition', [$from, $to])]);
    }

    public static function forPayment(): static
    {
        return static::withErrors(['payment_status' => lang('Orders.errors.payment')]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
