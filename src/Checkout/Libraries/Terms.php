<?php

declare(strict_types=1);

namespace IgniterShop\Checkout\Libraries;

use IgniterShop\Checkout\Config\Checkout as CheckoutConfig;
use IgniterShop\Pages\Services\PageService;
use IgniterShop\Pages\ViewModels\PageView;

/**
 * The terms and conditions a customer accepts at checkout: the current
 * published version of the terms page and its URL, plus the information
 * pages linked next to them. The version is stored on the order together
 * with the order's locale; the pair identifies the exact text the
 * customer saw.
 *
 * @internal
 */
final readonly class Terms
{
    private PageService $pages;
    private string $code;

    public function __construct(?PageService $pages = null)
    {
        $this->pages = $pages ?? new PageService();
        $this->code  = config(CheckoutConfig::class)->termsPageCode;
    }

    /**
     * The version to accept, null while the terms page is not published.
     */
    public function version(): ?string
    {
        $version = $this->pages->currentVersion($this->code);

        return $version === null ? null : (string) $version;
    }

    /**
     * Where the terms can be read in the locale, null when unpublished.
     */
    public function url(string $locale): ?string
    {
        return $this->pageUrl($this->code, $locale);
    }

    /**
     * Where a published page (by its code, e.g. `privacy`) can be read in
     * the locale, null when it is not published.
     */
    public function pageUrl(string $code, string $locale): ?string
    {
        $page = $this->pages->publishedByCode($code, $locale);

        if (! $page instanceof PageView) {
            return null;
        }

        $url = route_to('page', $page->slug);

        return is_string($url) ? $url : null;
    }

    /**
     * The information pages linked next to the terms (privacy, withdrawal,
     * complaints; CheckoutConfig::$infoPageCodes) in the locale, in their
     * configured order, as title => URL. Unpublished pages are left out.
     *
     * @return array<string, string>
     */
    public function infoLinks(string $locale): array
    {
        $links = [];

        foreach (config(CheckoutConfig::class)->infoPageCodes as $code) {
            if ($code === $this->code) {
                continue;
            }

            $page = $this->pages->publishedByCode($code, $locale);

            if (! $page instanceof PageView) {
                continue;
            }

            $url = route_to('page', $page->slug);

            if (is_string($url)) {
                $links[$page->title] = $url;
            }
        }

        return $links;
    }
}
