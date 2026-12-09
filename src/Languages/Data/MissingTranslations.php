<?php

declare(strict_types=1);

namespace IgniterShop\Languages\Data;

/**
 * Records of one kind (products, categories, …) that lack a translation.
 */
final readonly class MissingTranslations
{
    /**
     * @param string      $label already translated, e.g. "Products"
     * @param int         $count records without a translation
     * @param int         $total records of this kind
     * @param string|null $url   admin page that lists them
     */
    public function __construct(
        public string $label,
        public int $count,
        public int $total,
        public ?string $url = null,
    ) {
    }
}
