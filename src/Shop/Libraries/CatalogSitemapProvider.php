<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Data\SitemapEntry;
use IgniterShop\Shop\Services\StorefrontCatalog;
use Override;

/**
 * The storefront: home, every visible category and every active product,
 * each in the locales it has a slug in.
 */
class CatalogSitemapProvider implements SitemapProviderInterface
{
    private readonly StorefrontCatalog $catalog;
    private readonly LocaleUrls $urls;

    public function __construct(?StorefrontCatalog $catalog = null, ?LocaleUrls $urls = null)
    {
        $this->catalog = $catalog ?? new StorefrontCatalog();
        $this->urls    = $urls ?? new LocaleUrls();
    }

    /**
     * @return iterable<SitemapEntry>
     */
    #[Override]
    public function entries(): iterable
    {
        $products = $this->catalog->sitemapProducts();
        $home     = $this->urls->each('home', array_fill_keys($this->urls->locales(), []));

        if ($home !== []) {
            // The home page lists the newest products, so it changes with them.
            $dates = array_filter(array_column($products, 'updatedAt'), is_string(...));

            yield new SitemapEntry($home, $dates === [] ? null : max($dates));
        }

        yield from $this->entriesFor('shop-category', $this->catalog->sitemapCategories());

        yield from $this->entriesFor('shop-product', $products);
    }

    /**
     * @param list<array{slugs: array<string, string>, updatedAt: string|null}> $records
     *
     * @return iterable<SitemapEntry>
     */
    private function entriesFor(string $routeName, array $records): iterable
    {
        foreach ($records as $record) {
            $urls = $this->urls->each($routeName, array_map(static fn (string $slug): array => [$slug], $record['slugs']));

            if ($urls !== []) {
                yield new SitemapEntry($urls, $record['updatedAt']);
            }
        }
    }
}
