<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Data;

use IgniterShop\Shop\ViewModels\ImageView;

/**
 * The active product a request is for, in the customer's language: what the
 * request forms and request types need of it. Built by
 * Inquiries\Libraries\InquiryProducts.
 */
final readonly class InquiryProduct
{
    /**
     * @param list<InquiryVariant> $variants
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public array $variants,
        public ?ImageView $image = null,
    ) {
    }

    /**
     * Whether the customer chooses among several variants.
     */
    public function hasChoice(): bool
    {
        return count($this->variants) > 1;
    }

    public function variant(int $id): ?InquiryVariant
    {
        foreach ($this->variants as $variant) {
            if ($variant->id === $id) {
                return $variant;
            }
        }

        return null;
    }
}
