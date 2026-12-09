<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Exceptions;

/**
 * The item id is not in the current cart: it does not exist or belongs to
 * someone else's cart. Shown as a 404.
 */
class CartItemNotFoundException extends CartException
{
    public static function forItem(): static
    {
        return static::withErrors(['item' => lang('Cart.errors.itemNotFound')]);
    }
}
