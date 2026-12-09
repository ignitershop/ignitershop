<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Shop\Libraries\Sitemap;

/**
 * sitemap.xml and robots.txt for crawlers. The framework controller, not
 * BaseController: neither needs helpers, the session or a layout.
 */
class SeoController extends Controller
{
    /**
     * Paths crawlers are asked to skip: private or per-visitor pages.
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
     * absolute URL of this deployment.
     */
    public function robots(): ResponseInterface
    {
        $base  = rtrim((string) parse_url(site_url('/'), PHP_URL_PATH), '/');
        $lines = ['User-agent: *'];

        foreach (self::DISALLOWED_PATHS as $path) {
            $lines[] = 'Disallow: ' . $base . '/' . $path;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: ' . url_to('sitemap');

        return $this->response
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setBody(implode("\n", $lines) . "\n");
    }
}
