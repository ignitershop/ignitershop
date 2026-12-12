<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Core\Config\PrivatePaths;
use IgniterShop\Shop\Libraries\Sitemap;

/**
 * sitemap.xml and robots.txt for crawlers. The framework controller, not
 * BaseController: neither needs helpers, the session or a layout.
 */
class SeoController extends Controller
{
    /**
     * @deprecated since the private pages moved to Config\PrivatePaths: robots.txt now
     *             disallows PrivatePaths::$disallow only, and the other private pages
     *             are kept out of the index with a noindex header. Nothing reads this.
     */
    public const array DISALLOWED_PATHS = ['admin', 'cart', 'checkout', 'login', 'register', 'auth'];

    public function sitemap(): ResponseInterface
    {
        return $this->response
            ->setHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->setBody((new Sitemap())->xml());
    }

    /**
     * A route rather than a static file, so the sitemap line carries the
     * absolute URL of this deployment. Only PrivatePaths::$disallow is
     * forbidden here; the other private pages stay crawlable so a crawler
     * can read their noindex header (see PrivatePaths).
     */
    public function robots(): ResponseInterface
    {
        $base  = rtrim((string) parse_url(site_url('/'), PHP_URL_PATH), '/');
        $lines = ['User-agent: *'];

        foreach (config(PrivatePaths::class)->disallow as $path) {
            $lines[] = 'Disallow: ' . $base . '/' . ltrim($path, '/');
        }

        $lines[] = '';
        $lines[] = 'Sitemap: ' . url_to('sitemap');

        return $this->response
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setBody(implode("\n", $lines) . "\n");
    }
}
