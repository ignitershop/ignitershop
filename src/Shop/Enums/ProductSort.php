<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Enums;

/**
 * Orders a product listing can be sorted in; the value is the `sort`
 * query parameter.
 */
enum ProductSort: string
{
    /**
     * The order the admin set for the category, then the newest; the
     * default of a category page.
     */
    case Recommended = 'recommended';

    case Newest    = 'newest';
    case PriceAsc  = 'price_asc';
    case PriceDesc = 'price_desc';

    /**
     * An unknown or missing value falls back to the recommended order.
     */
    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::default()) : self::default();
    }

    public static function default(): self
    {
        return self::Recommended;
    }

    public function label(): string
    {
        return lang('Shop.sort.' . $this->value);
    }
}
