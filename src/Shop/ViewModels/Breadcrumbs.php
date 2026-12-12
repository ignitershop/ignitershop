<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

use IgniterShop\Shop\Libraries\CategoryUrl;

/**
 * The path to a storefront page (Home › Category › Subcategory › Product),
 * shown above the page and given to search engines as a schema.org
 * BreadcrumbList.
 *
 * @internal
 */
final readonly class Breadcrumbs
{
    /**
     * @param list<array{name: string, url: string}> $items from the home page to the current page
     */
    public function __construct(public array $items)
    {
    }

    /**
     * Home, then the categories from the top down, then an optional last
     * item (a product).
     *
     * @param list<CategoryView>                    $trail top category first
     * @param array{name: string, url: string}|null $last
     */
    public static function to(string $homeName, string $homeUrl, array $trail, ?array $last = null): self
    {
        $items = [['name' => $homeName, 'url' => $homeUrl]];

        foreach ($trail as $category) {
            $items[] = ['name' => $category->name, 'url' => CategoryUrl::fromPath($category->urlPath())];
        }

        if ($last !== null) {
            $items[] = $last;
        }

        return new self($items);
    }

    /**
     * schema.org BreadcrumbList, encoded to be safe inside <script>.
     */
    public function jsonLd(): string
    {
        $list = [];

        foreach ($this->items as $index => $item) {
            $list[] = [
                '@type'    => 'ListItem',
                'position' => $index + 1,
                'name'     => $item['name'],
                'item'     => $item['url'],
            ];
        }

        return json_encode([
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $list,
        ], ProductJsonLd::FLAGS);
    }
}
