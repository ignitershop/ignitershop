<?php

declare(strict_types=1);

namespace IgniterShop\Pages\ViewModels;

/**
 * A link to a published page, e.g. in the footer.
 *
 * @internal
 */
final readonly class PageLink
{
    public function __construct(
        public ?string $code,
        public string $title,
        public string $slug,
    ) {
    }

    public function url(): string
    {
        return url_to('page', $this->slug);
    }
}
