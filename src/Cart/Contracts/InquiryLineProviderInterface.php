<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Contracts;

use IgniterShop\Cart\Data\CartLineInput;

/**
 * Prices the cart lines that are accepted made-to-measure quotes
 * (cart_items.inquiry_id). The Cart domain stores no price; the provider
 * reads name, price, quantity and tax class from the quote every time and
 * marks a quote that can no longer be ordered as not purchasable.
 *
 * Set in Cart::$inquiryLineProvider (the Inquiries domain does it in its
 * Registrar).
 */
interface InquiryLineProviderInterface
{
    /**
     * @param list<array{itemId: int, inquiryId: int, quantity: int}> $items
     *
     * @return list<CartLineInput> one line per item, with the item's id and inquiry id
     */
    public function lines(array $items, string $locale): array;
}
