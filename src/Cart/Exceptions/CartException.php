<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Exceptions;

use IgniterShop\Cart\Libraries\StockPolicy;
use RuntimeException;

/**
 * A cart change was refused. getErrors() holds translated messages per
 * field, ready to show to the customer.
 */
class CartException extends RuntimeException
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

    public static function forVariantUnavailable(): static
    {
        return static::withErrors(['variant_id' => lang('Cart.errors.variantUnavailable')]);
    }

    public static function forPersonalization(): static
    {
        return static::withErrors(['variant_id' => lang('Cart.errors.personalization')]);
    }

    public static function forQuantity(): static
    {
        return static::withErrors(['quantity' => lang('Cart.errors.quantity', [1, StockPolicy::MAX_QUANTITY])]);
    }

    public static function forStock(int $available): static
    {
        return static::withErrors([
            'quantity' => $available > 0
                ? lang('Cart.errors.stock', [$available])
                : lang('Cart.errors.outOfStock'),
        ]);
    }

    public static function forFixedQuantity(): static
    {
        return static::withErrors(['quantity' => lang('Cart.errors.fixedQuantity')]);
    }

    public static function forOrdered(): static
    {
        return static::withErrors(['cart' => lang('Cart.errors.ordered')]);
    }

    public static function forUnknownShippingMethod(): static
    {
        return static::withErrors(['shipping_method_code' => lang('Cart.errors.shippingMethod')]);
    }

    public static function forUnknownPaymentMethod(): static
    {
        return static::withErrors(['payment_method_code' => lang('Cart.errors.paymentMethod')]);
    }

    public static function forPickupPoint(): static
    {
        return static::withErrors(['pickup_point' => lang('Cart.errors.pickupPoint')]);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
