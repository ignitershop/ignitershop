<?php

declare(strict_types=1);

namespace IgniterShop\Pages\ViewModels;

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

    public function documentTitle(): string
    {
        return $this->metaTitle !== '' ? $this->metaTitle : $this->title;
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
