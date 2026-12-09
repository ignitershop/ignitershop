<?php

declare(strict_types=1);

namespace IgniterShop\Search\Data;

/**
 * An engine-neutral search on one index: the text, the filters every
 * document must match, the facets to count, the sort and the page. A
 * SearchEngineInterface translates it into its own API.
 */
final readonly class SearchQuery
{
    /**
     * @param list<SearchFilter>          $filters   all must match
     * @param list<string>                $facets    attributes whose values are counted
     * @param array<string, 'asc'|'desc'> $sort      attribute => direction; empty: by relevance
     * @param int                         $perPage   0: no hits, only the total and the facets
     * @param list<string>                $retrieve  attributes of the hits' documents; empty: all
     * @param list<string>                $highlight attributes returned with the matches between Highlight::PRE and Highlight::POST
     * @param list<string>                $crop      attributes cut to about $cropWords words around the match
     */
    public function __construct(
        public string $text = '',
        public array $filters = [],
        public array $facets = [],
        public array $sort = [],
        public int $page = 1,
        public int $perPage = 20,
        public array $retrieve = [],
        public array $highlight = [],
        public array $crop = [],
        public int $cropWords = 20,
    ) {
    }
}
