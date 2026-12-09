<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Pictures of the shop's own pages uploaded in the admin (home and about
 * page photos, the logos), see IgniterShop\Shop\Services\SiteImages.
 *
 * `.env` overrides use the `siteimages.` prefix (the class name in lower case), e.g.
 *
 *     siteimages.path     = media/site/
 *     siteimages.maxBytes = 10485760
 */
class SiteImages extends BaseConfig
{
    /**
     * Folder under public/ the pictures are written to. The stored setting
     * is the path under public/ (`media/site/ab12….jpg`), so the storefront
     * and catalog:export see an ordinary picture path.
     */
    public string $path = 'media/site/';

    /**
     * Largest accepted upload, in bytes.
     */
    public int $maxBytes = 8 * 1024 * 1024;

    /**
     * Longest accepted side and most pixels of an upload; GD decodes the
     * whole picture, so this bounds the memory it takes.
     */
    public int $maxSide = 8000;

    public int $maxPixels = 40_000_000;

    /**
     * Quality the pictures are written again with (JPEG and WebP).
     */
    public int $quality = 88;

    /**
     * Pictures the "choose from uploaded" list shows, newest first.
     */
    public int $libraryLimit = 60;
}
