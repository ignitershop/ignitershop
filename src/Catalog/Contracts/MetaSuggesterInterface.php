<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Contracts;

use IgniterShop\Catalog\Data\MetaSubject;
use IgniterShop\Catalog\Data\MetaSuggestion;

/**
 * Suggests the title and meta description of a catalog page when the
 * admin leaves them empty. The storefront uses the suggestion, and the
 * admin shows it as a preview, so both always agree.
 *
 * Swap the implementation with `Config\Seo::$suggester` (or `.env`
 * `seo.suggester`), e.g. for other templates or a language-specific style.
 */
interface MetaSuggesterInterface
{
    public function suggest(MetaSubject $subject): MetaSuggestion;
}
