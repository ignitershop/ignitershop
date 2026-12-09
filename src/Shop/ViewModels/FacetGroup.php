<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * A group of facet checkboxes: the categories, or the values of one
 * option such as the sizes.
 *
 * @internal
 */
final readonly class FacetGroup
{
    /**
     * @param string            $param   query parameter of the checkboxes: `category` or `value`
     * @param list<FacetOption> $options
     */
    public function __construct(
        public string $label,
        public string $param,
        public array $options,
    ) {
    }
}
