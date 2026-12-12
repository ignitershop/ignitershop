<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * A visible category, texts in the requested locale.
 *
 * @internal
 */
final readonly class CategoryView
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public string $description = '',
        public string $metaTitle = '',
        public string $metaDescription = '',
        public ?ImageView $image = null,
        // A section for businesses (or a category in one): prices without VAT
        public bool $business = false,
        // The slugs from the top category down to this one ("home/kitchen"); the slug alone when empty
        public string $path = '',
    ) {
    }

    /**
     * The path of the storefront URL: see CategoryUrl.
     */
    public function urlPath(): string
    {
        // A view built by hand (a test, an add-on) has no tree to take a path from; a top category's path is its slug
        return $this->path !== '' ? $this->path : $this->slug;
    }

    /**
     * The description as safe HTML (Markdown, see docs/rich-text.md).
     */
    public function descriptionHtml(): string
    {
        return service('richText')->toHtml($this->description);
    }
}
