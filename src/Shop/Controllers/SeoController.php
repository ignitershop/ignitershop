<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Config\PrivatePaths;
use IgniterShop\Core\Libraries\ShopLocales;
use IgniterShop\Shop\Libraries\Sitemap;

/**
 * sitemap.xml and robots.txt for crawlers. The framework controller, not
 * BaseController: neither needs helpers, the session or a layout.
 */
class SeoController extends Controller
{
    public function sitemap(): ResponseInterface
    {
        return $this->response
            ->setHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->setBody((new Sitemap())->xml());
    }

    /**
     * A route rather than a static file, so the sitemap line carries the
     * absolute URL of this deployment. The private pages (PrivatePaths) are
     * disallowed in the default language and under every language prefix.
     */
    public function robots(): ResponseInterface
    {
        $base  = rtrim((string) parse_url(site_url('/'), PHP_URL_PATH), '/');
        $lines = ['User-agent: *'];

        foreach (config(PrivatePaths::class)->paths as $path) {
            foreach (['', ...array_map(static fn (string $locale): string => $locale . '/', ShopLocales::prefixed())] as $prefix) {
                $lines[] = 'Disallow: ' . $base . '/' . $prefix . $path;
            }
        }

        $lines[] = '';
        $lines[] = 'Sitemap: ' . url_to('sitemap');

        return $this->response
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setBody(implode("\n", $lines) . "\n");
    }
}
