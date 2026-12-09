<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Libraries;

use IgniterShop\Pages\Services\PageService;
use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Data\SitemapEntry;
use IgniterShop\Shop\Libraries\LocaleUrls;
use Override;

/**
 * Every published page in sitemap.xml, in the locales it has a slug in.
 * Registered from IgniterShop\Pages\Config\Registrar.
 */
class PagesSitemapProvider implements SitemapProviderInterface
{
    private readonly PageService $pages;
    private readonly LocaleUrls $urls;

    public function __construct(?PageService $pages = null, ?LocaleUrls $urls = null)
    {
        $this->pages = $pages ?? new PageService();
        $this->urls  = $urls ?? new LocaleUrls();
    }

    /**
     * @return iterable<SitemapEntry>
     */
    #[Override]
    public function entries(): iterable
    {
        foreach ($this->pages->sitemapPages() as $page) {
            $urls = $this->urls->each('page', array_map(static fn (string $slug): array => [$slug], $page['slugs']));

            if ($urls !== []) {
                yield new SitemapEntry($urls, $page['updatedAt']);
            }
        }
    }
}
