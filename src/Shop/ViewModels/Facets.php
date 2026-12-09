<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * Filters a customer can narrow a listing with.
 *
 * @internal
 */
final readonly class Facets
{
    /**
     * @param list<FacetGroup> $groups
     * @param int|null         $priceMin cheapest "from" price in the listing, cents
     * @param int|null         $priceMax dearest "from" price in the listing, cents
     */
    public function __construct(
        public array $groups,
        public ?int $priceMin,
        public ?int $priceMax,
    ) {
    }
}
