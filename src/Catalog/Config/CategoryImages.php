<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

/**
 * Category image uploads: the same processing and limits as product
 * images (ProductImages), in their own folders. Override in `.env` with the
 * `categoryImages.` prefix.
 */
class CategoryImages extends ProductImages
{
    public string $originalsPath = WRITEPATH . 'media/categories/';
    public string $publicPath    = FCPATH . 'media/categories/';
    public string $publicUrl     = 'media/categories/';

    /**
     * Rendition widths: tiles on the home page and in the menu, and the
     * large one for sharing (og:image).
     *
     * @var list<int>
     */
    public array $widths = [320, 640, 1200];
}
