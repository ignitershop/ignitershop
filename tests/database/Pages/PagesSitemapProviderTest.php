<?php

declare(strict_types=1);

namespace Tests\Database\Pages;

use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Pages\Libraries\PagesSitemapProvider;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Locales;

/**
 * @internal
 */
final class PagesSitemapProviderTest extends DatabaseTestCase
{
    public function testIsRegisteredWithTheShopSitemap(): void
    {
        $this->assertContains(PagesSitemapProvider::class, OrderedList::classes(config(Shop::class)->sitemapProviders));
    }

    public function testListsPublishedPagesOnly(): void
    {
        setting('Languages.enabled', []);

        $pages = new PageService();
        $pages->create(['is_published' => true], [
            Locales::default() => ['title' => 'Obchodné podmienky'],
            Locales::second()  => ['title' => 'Terms'],
        ]);
        $pages->create([], [Locales::default() => ['title' => 'Koncept']]);

        $entries = iterator_to_array((new PagesSitemapProvider())->entries(), false);

        $this->assertCount(1, $entries);
        // Only languages switched on in the shop are listed.
        $this->assertSame([Locales::default() => url_to('page', 'obchodne-podmienky')], $entries[0]->urls);
        $this->assertNotNull($entries[0]->lastModified);
    }
}
