<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

/**
 * The URLs of the current page in each language, as its controller worked
 * them out (LocaleUrls::alternates()), for the language switcher in the
 * header. A shared service, so it lives for one request only (worker mode
 * resets services between requests).
 */
class PageAlternates
{
    /**
     * @var array<string, string> locale => URL
     */
    private array $urls = [];

    /**
     * @param array<string, string> $urls locale => URL
     */
    public function set(array $urls): void
    {
        $this->urls = $urls;
    }

    /**
     * @return array<string, string> locale => URL
     */
    public function all(): array
    {
        return $this->urls;
    }
}
