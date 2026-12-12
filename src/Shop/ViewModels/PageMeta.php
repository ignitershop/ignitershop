<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * The <head> of a storefront page: title, meta description, canonical URL,
 * hreflang alternates, Open Graph type and image, and optional JSON-LD.
 *
 * @internal
 */
final readonly class PageMeta
{
    public const int DESCRIPTION_LENGTH = 160;

    public string $description;

    /**
     * og:title: the page's own name, since og:site_name already names the shop.
     */
    public string $socialTitle;

    /**
     * @param array<string, string> $alternates  hreflang => absolute URL, x-default included
     * @param string                $type        Open Graph type: website or product
     * @param list<string>          $jsonLd      schema.org blocks (product, breadcrumbs, organization), each already encoded to be safe inside <script>
     * @param ImageView|null        $image       og:image, the main product image
     * @param string|null           $socialTitle og:title; null: the title
     * @param bool                  $noindex     keep the page out of search results (an empty category), links still followed
     */
    public function __construct(
        public string $title,
        string $description,
        public string $canonical,
        public array $alternates = [],
        public string $type = 'website',
        public array $jsonLd = [],
        public ?ImageView $image = null,
        ?string $socialTitle = null,
        public bool $noindex = false,
    ) {
        $this->description = self::summarise($description);
        $this->socialTitle = $socialTitle ?? $title;
    }

    /**
     * Plain text on one line, cut at a word boundary to fit a search
     * result snippet.
     */
    public static function summarise(string $text, int $length = self::DESCRIPTION_LENGTH): string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));

        if (mb_strlen($plain) <= $length) {
            return $plain;
        }

        $cut       = mb_substr($plain, 0, $length - 1);
        $lastSpace = mb_strrpos($cut, ' ');

        if ($lastSpace !== false && $lastSpace > $length / 2) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,.;:-') . '…';
    }
}
