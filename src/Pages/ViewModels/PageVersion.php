<?php

declare(strict_types=1);

namespace IgniterShop\Pages\ViewModels;

use CodeIgniter\I18n\Time;
use IgniterShop\Pages\Libraries\PlainText;

/**
 * One locale of a published version of a page, exactly as it was published.
 *
 * @internal
 */
final readonly class PageVersion
{
    public function __construct(
        public int $pageId,
        public int $version,
        public string $locale,
        public string $title,
        public string $body,
        public Time $publishedAt,
    ) {
    }

    public function bodyHtml(): string
    {
        return PlainText::toHtml($this->body);
    }
}
