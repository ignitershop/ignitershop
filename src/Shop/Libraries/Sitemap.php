<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Cache\CacheInterface;
use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Shop\Config\Shop;
use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Data\SitemapEntry;
use InvalidArgumentException;
use XMLWriter;

/**
 * sitemap.xml from every registered SitemapProviderInterface, cached for a short
 * while: a new or changed page shows up within Shop::$sitemapCacheTtl.
 *
 * @internal
 */
final readonly class Sitemap
{
    public const string CACHE_KEY = 'shop_sitemap_xml';

    private Shop $config;
    private CacheInterface $cache;

    public function __construct(?Shop $config = null, ?CacheInterface $cache = null)
    {
        $this->config = $config ?? config(Shop::class);
        $this->cache  = $cache ?? service('cache');
    }

    public function xml(): string
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $xml = $this->build();
        $this->cache->save(self::CACHE_KEY, $xml, $this->config->sitemapCacheTtl);

        return $xml;
    }

    public function forget(): void
    {
        $this->cache->delete(self::CACHE_KEY);
    }

    /**
     * The sitemap built afresh, bypassing the cache.
     */
    public function build(): string
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $writer->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');

        foreach ($this->providers() as $provider) {
            foreach ($provider->entries() as $entry) {
                $this->writeEntry($writer, $entry);
            }
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * @return list<SitemapProviderInterface>
     */
    private function providers(): array
    {
        $providers = [];

        foreach (OrderedList::classes($this->config->sitemapProviders) as $class) {
            $provider = new $class();

            if (! $provider instanceof SitemapProviderInterface) {
                throw new InvalidArgumentException($class . ' does not implement ' . SitemapProviderInterface::class . '.');
            }

            $providers[] = $provider;
        }

        return $providers;
    }

    private function writeEntry(XMLWriter $writer, SitemapEntry $entry): void
    {
        $lastModified = $entry->lastModifiedW3c();

        foreach ($entry->urls as $url) {
            $writer->startElement('url');
            $writer->writeElement('loc', $url);

            if ($lastModified !== null) {
                $writer->writeElement('lastmod', $lastModified);
            }

            if (count($entry->urls) > 1) {
                foreach ($entry->urls as $locale => $alternate) {
                    $writer->startElement('xhtml:link');
                    $writer->writeAttribute('rel', 'alternate');
                    $writer->writeAttribute('hreflang', $locale);
                    $writer->writeAttribute('href', $alternate);
                    $writer->endElement();
                }
            }

            $writer->endElement();
        }
    }
}
