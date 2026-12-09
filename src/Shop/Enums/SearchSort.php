<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Enums;

/**
 * Orders of the search results; the value is the `sort` query parameter.
 */
enum SearchSort: string
{
    case Relevance = 'relevance';
    case Newest    = 'newest';
    case PriceAsc  = 'price_asc';
    case PriceDesc = 'price_desc';

    /**
     * An unknown or missing value falls back to relevance.
     */
    public static function fromQuery(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Relevance) : self::Relevance;
    }

    public function label(): string
    {
        return lang('Shop.sort.' . $this->value);
    }

    /**
     * The listing order for the database, which has no relevance.
     */
    public function listingSort(): ProductSort
    {
        return match ($this) {
            self::PriceAsc  => ProductSort::PriceAsc,
            self::PriceDesc => ProductSort::PriceDesc,
            default         => ProductSort::Newest,
        };
    }
}
