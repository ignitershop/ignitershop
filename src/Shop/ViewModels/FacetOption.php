<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * One checkbox of a facet.
 *
 * @internal
 */
final readonly class FacetOption
{
    /**
     * @param int|null $count matching products; null when unknown (database fallback)
     */
    public function __construct(
        public int $id,
        public string $label,
        public ?int $count,
        public bool $selected,
    ) {
    }
}
