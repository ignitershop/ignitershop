<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Enums;

/**
 * Which cart lines a discount applies to.
 */
enum DiscountScope: string
{
    case Order      = 'order';
    case Categories = 'categories';
    case Products   = 'products';

    public function label(): string
    {
        return lang('Discounts.scopes.' . $this->value);
    }
}
