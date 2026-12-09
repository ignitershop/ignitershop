<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Enums;

/**
 * Why a cart line cannot be bought right now. Such a line is shown with a
 * warning and left out of the totals; checkout refuses the cart.
 */
enum LineIssue: string
{
    /**
     * The product is no longer active, or the variant was removed.
     */
    case Inactive = 'inactive';

    /**
     * Nothing left in stock.
     */
    case OutOfStock = 'out_of_stock';

    /**
     * Fewer pieces in stock than the line asks for.
     */
    case InsufficientStock = 'insufficient_stock';

    /**
     * A made-to-measure quote that is no longer valid, declined or already
     * ordered.
     */
    case QuoteUnavailable = 'quote_unavailable';

    public function message(int $available = 0): string
    {
        return lang('Cart.issues.' . $this->value, [$available]);
    }
}
