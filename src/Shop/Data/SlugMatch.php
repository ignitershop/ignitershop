<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Data;

/**
 * The record a URL slug points to, and the slug its page should live at
 * in the requested locale. They differ when a default-locale link is opened
 * in another locale that has its own slug: the page redirects there.
 */
final readonly class SlugMatch
{
    public function __construct(
        public int $id,
        public string $canonicalSlug,
    ) {
    }

    public function isCanonical(string $slug): bool
    {
        return $slug === $this->canonicalSlug;
    }
}
