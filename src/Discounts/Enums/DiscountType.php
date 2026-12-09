<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Enums;

enum DiscountType: string
{
    /**
     * A share of the eligible goods; value in basis points (1000 = 10 %).
     */
    case Percentage = 'percentage';

    /**
     * A fixed amount off the eligible goods; value in gross cents.
     */
    case FixedAmount = 'fixed_amount';

    /**
     * The shipping price is waived; the goods are not discounted.
     */
    case FreeShipping = 'free_shipping';

    public function label(): string
    {
        return lang('Discounts.types.' . $this->value);
    }
}
