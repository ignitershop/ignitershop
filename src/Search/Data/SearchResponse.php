<?php

declare(strict_types=1);

namespace IgniterShop\Search\Data;

/**
 * What a search engine found for a SearchQuery.
 */
final readonly class SearchResponse
{
    /**
     * @param list<IndexHit>                                         $hits
     * @param int                                                    $total       matching documents (may be an estimate)
     * @param array<string, array<array-key, int>>                   $facetCounts facet attribute => value => matching documents
     * @param array<string, array{min?: float|int, max?: float|int}> $facetStats  numeric facet attribute => its range among the matches
     */
    public function __construct(
        public array $hits,
        public int $total,
        public array $facetCounts = [],
        public array $facetStats = [],
    ) {
    }
}
