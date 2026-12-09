<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Data;

/**
 * A suggested page title and meta description for a search result.
 */
final readonly class MetaSuggestion
{
    public function __construct(
        public string $title,
        public string $description,
    ) {
    }
}
