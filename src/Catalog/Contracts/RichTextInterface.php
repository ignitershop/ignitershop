<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Contracts;

/**
 * Turns a stored description (product, category) into safe HTML for the
 * storefront and into plain text for meta tags, feeds, JSON-LD and search.
 * The default is Libraries\MarkdownText; swap it in
 * Config\RichText::$renderer.
 */
interface RichTextInterface
{
    /**
     * HTML that is safe to print without escaping: whatever the admin
     * typed, no raw HTML, scripts or unsafe links get through.
     */
    public function toHtml(string $text): string;

    /**
     * The same text without formatting or HTML tags, on one line.
     */
    public function toText(string $text): string;
}
