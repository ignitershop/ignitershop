<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Contracts;

use IgniterShop\Shop\Data\SitemapEntry;

/**
 * A source of sitemap.xml URLs. Register an implementation in
 * IgniterShop\Shop\Config\Shop::$sitemapProviders (from the domain's own
 * Config/Registrar.php). It is created without constructor arguments.
 */
interface SitemapProviderInterface
{
    /**
     * Public pages only: nothing behind a login and nothing unpublished.
     *
     * @return iterable<SitemapEntry>
     */
    public function entries(): iterable;
}
