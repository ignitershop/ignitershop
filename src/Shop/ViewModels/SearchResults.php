<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * One page of a product search or of a filtered category listing.
 *
 * @internal
 */
final readonly class SearchResults
{
    /**
     * @param list<SearchHit> $hits
     * @param Facets|null     $facets     null when there are none (database search)
     * @param bool            $fromEngine whether a search engine answered
     */
    public function __construct(
        public array $hits,
        public int $total,
        public ?Facets $facets,
        public bool $fromEngine,
    ) {
    }

    public static function none(): self
    {
        return new self([], 0, null, false);
    }

    /**
     * @return list<ProductCard>
     */
    public function cards(): array
    {
        return array_map(static fn (SearchHit $hit): ProductCard => $hit->card, $this->hits);
    }
}
