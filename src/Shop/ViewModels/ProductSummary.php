<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * A product as a page outside the storefront listings shows it (see
 * ProductSummaryProviderInterface): name, slug for its link, main photo
 * and the price of its cheapest variant.
 */
final readonly class ProductSummary
{
    /**
     * @param int            $price       cents the visitor sees first: without VAT in a section for businesses, else with VAT
     * @param bool           $priceVaries whether other variants cost more, shown as "from"
     * @param ImageView|null $image       the main image
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public int $price,
        public bool $priceVaries,
        public ?ImageView $image = null,
    ) {
    }
}
