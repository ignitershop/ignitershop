<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Cells;

use IgniterShop\Cart\Entities\Cart;
use IgniterShop\Cart\Services\CartService;
use IgniterShop\Checkout\Libraries\PickupPointStep;

/**
 * The pickup point step under the chosen shipping method of the checkout.
 *
 * @internal
 */
final class PickupPointCell
{
    /**
     * @param array<string, string> $errors
     */
    public function checkout(string $methodCode, array $errors = []): string
    {
        $cart = (new CartService())->current();

        if (! $cart instanceof Cart || $cart->shipping_method_code !== $methodCode) {
            return '';
        }

        return (new PickupPointStep())->render($cart, service('request')->getLocale(), $errors);
    }
}
