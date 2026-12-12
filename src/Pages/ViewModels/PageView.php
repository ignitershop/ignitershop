<?php

declare(strict_types=1);

namespace IgniterShop\Pages\ViewModels;

use IgniterShop\Catalog\Config\Seo;
use IgniterShop\Catalog\Libraries\DefaultMetaSuggester;
use IgniterShop\Pages\Libraries\PlainText;

/**
 * A published page in one locale, with the default locale filling in
 * fields the requested locale lacks. `slug` is where the page lives in the
 * requested locale.
 *
 * @internal
 */
final readonly class PageView
{
    public function __construct(
        public int $id,
        public ?string $code,
        public string $title,
        public string $slug,
        public string $body,
        public string $metaTitle,
        public string $metaDescription,
    ) {
    }

    /**
     * The body as escaped HTML paragraphs.
     */
    public function bodyHtml(): string
    {
        return PlainText::toHtml($this->body);
    }

    /**
     * The meta title as written, else the page's title followed by the shop
     * name the way categories and products are titled ("Title | Shop", in the
     * language's format, cut to the title length); no suffix when the title
     * already ends with the shop name.
     */
    public function documentTitle(string $site = '', ?string $locale = null): string
    {
        if ($this->metaTitle !== '') {
            return $this->metaTitle;
        }

        $site = trim($site);

        if ($site === '' || str_ends_with(mb_strtolower($this->title), mb_strtolower($site))) {
            return $this->title;
        }

        return DefaultMetaSuggester::titleWithSite($this->title, $site, $locale ?? service('request')->getLocale(), config(Seo::class)->titleLength);
    }

    /**
     * The meta description, or the start of the body on one line.
     */
    public function description(int $length = 160): string
    {
        $text = $this->metaDescription !== '' ? $this->metaDescription : $this->body;
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) <= $length ? $text : rtrim(mb_substr($text, 0, $length - 1)) . '…';
    }
}
