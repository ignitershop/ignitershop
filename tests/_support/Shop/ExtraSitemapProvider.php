<?php

declare(strict_types=1);

namespace Tests\Support\Shop;

use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Data\SitemapEntry;
use IgniterShop\Testing\Locales;
use Override;

/**
 * A provider another domain would register.
 */
class ExtraSitemapProvider implements SitemapProviderInterface
{
    #[Override]
    public function entries(): iterable
    {
        yield new SitemapEntry([Locales::default() => site_url('page/terms?a=1&b=2')]);
    }
}
