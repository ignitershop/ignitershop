<?php

declare(strict_types=1);

namespace IgniterShop\Search\Data;

/**
 * One document found by a search engine.
 */
final readonly class IndexHit
{
    /**
     * @param array<string, mixed>  $document  the retrieved attributes, as indexed
     * @param array<string, string> $formatted highlighted (and cropped) attributes, the matches
     *                                         between Highlight::PRE and Highlight::POST; they
     *                                         become HTML only through Highlight::toHtml()
     */
    public function __construct(
        public array $document,
        public array $formatted = [],
    ) {
    }
}
