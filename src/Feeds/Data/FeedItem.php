<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Data;

use IgniterShop\Shop\Enums\StockState;

/**
 * One variant of an active product, as every feed format needs it.
 * Prices are gross cents (VAT included), URLs are absolute.
 */
final readonly class FeedItem
{
    /**
     * @param string|null                              $groupId        the product id when the product has more than one variant
     * @param string                                   $title          product name with the variant's option values
     * @param string                                   $variantLabel   option values, e.g. "green, M"; empty without options
     * @param int|null                                 $compareAtGross the struck-through price, only when higher than the price
     * @param int                                      $deliveryDays   0 in stock, a made-to-order lead time, else the configured backorder days
     * @param list<string>                             $images         the variant's own images first; the first is the main one
     * @param list<string>                             $categoryPath   names from the top category down to the main category
     * @param list<array{name: string, value: string}> $options        option name => value of this variant
     * @param list<array{name: string, value: string}> $specs          product parameters with a name
     */
    public function __construct(
        public int $productId,
        public int $variantId,
        public string $sku,
        public ?string $groupId,
        public string $title,
        public string $productName,
        public string $variantLabel,
        public string $description,
        public string $url,
        public array $images,
        public int $priceGross,
        public ?int $compareAtGross,
        public string $currency,
        public StockState $stock,
        public int $deliveryDays,
        public ?string $gtin,
        public string $brand,
        public array $categoryPath,
        public ?string $colour = null,
        public ?int $weightGrams = null,
        public array $options = [],
        public array $specs = [],
    ) {
    }

    public function isDiscounted(): bool
    {
        return $this->compareAtGross !== null && $this->compareAtGross > $this->priceGross;
    }

    public function mainImage(): ?string
    {
        return $this->images[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public function additionalImages(int $limit): array
    {
        return array_slice($this->images, 1, $limit);
    }
}
