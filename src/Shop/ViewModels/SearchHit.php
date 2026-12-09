<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * A product in search results: its card, plus the name and a snippet as
 * safe HTML with the matched words in <mark> (see Highlight::toHtml()).
 * The card carries the same HTML, so the shared card partial shows it.
 *
 * @internal
 */
final readonly class SearchHit
{
    public function __construct(
        public ProductCard $card,
        public string $nameHtml,
        public string $snippetHtml,
    ) {
    }

    public static function of(ProductCard $card, string $nameHtml, string $snippetHtml): self
    {
        return new self($card->withHighlights($nameHtml, $snippetHtml), $nameHtml, $snippetHtml);
    }
}
