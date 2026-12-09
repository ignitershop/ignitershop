<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Data;

/**
 * What the cells of the product page slots (`shop.product.details`,
 * `shop.product.buy`, `shop.product.facts`, see docs/slots.md) receive as
 * `product`: the product, the variant chosen when the page opens, which
 * variants need personalisation, and the storefront values of the product
 * extensions (Catalog\Contracts\ProductExtensionInterface::storefrontValues()).
 */
final readonly class ProductPageContext
{
    /**
     * @param int|null                                                 $preselectedVariantId   the variant chosen when the page opens, null when none can be ordered
     * @param bool                                                     $isMadeToMeasure        made to the customer's specification (no right of withdrawal)
     * @param list<int>                                                $personalizedVariantIds variants that need personalisation before buying (Availability::Personalized)
     * @param bool                                                     $isPersonalizedOnly     every variant needs it
     * @param array<string, array<string, bool|float|int|string|null>> $extensions             storefront values by extension key
     */
    public function __construct(
        public int $productId,
        public string $name,
        public ?int $preselectedVariantId = null,
        public bool $isMadeToMeasure = false,
        public array $personalizedVariantIds = [],
        public bool $isPersonalizedOnly = false,
        public array $extensions = [],
    ) {
    }

    /**
     * One storefront value of an extension, e.g. value('gift_wrap',
     * 'wrappable'); $default when the extension or the value is missing.
     */
    public function value(string $extension, string $name, bool|float|int|string|null $default = null): bool|float|int|string|null
    {
        return $this->extensions[$extension][$name] ?? $default;
    }

    public function hasPersonalizedVariants(): bool
    {
        return $this->personalizedVariantIds !== [];
    }
}
