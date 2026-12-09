<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Data;

/**
 * What a search result is built from: the kind of page, its name and
 * text (a description, a short description, …) in one locale.
 */
final readonly class MetaSubject
{
    public const string CATEGORY = 'category';
    public const string PRODUCT  = 'product';

    public function __construct(
        public string $kind,
        public string $name,
        public string $text,
        public string $locale,
    ) {
    }
}
