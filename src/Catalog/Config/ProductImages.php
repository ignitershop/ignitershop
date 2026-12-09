<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Product image uploads.
 *
 * Storage:
 * - originalsPath, outside the web root: the processed original of each
 *   upload (re-encoded, without metadata), kept to regenerate renditions;
 * - publicPath, inside the web root: the renditions the storefront links
 *   to, served as static files under publicUrl.
 *
 * Both hold only files this domain wrote, under random names
 * ("ab/ab12…cd-640.webp"); the uploaded file itself is never moved or kept.
 */
class ProductImages extends BaseConfig
{
    public string $originalsPath = WRITEPATH . 'media/products/';
    public string $publicPath    = FCPATH . 'media/products/';

    /**
     * URL path of publicPath, relative to the base URL.
     */
    public string $publicUrl = 'media/products/';

    /**
     * Largest accepted upload, in bytes.
     */
    public int $maxBytes = 10 * 1024 * 1024;

    /**
     * Longest accepted side, in pixels.
     */
    public int $maxSide = 8000;

    /**
     * Most pixels accepted, so decoding fits in memory (GD needs about
     * 5 bytes a pixel, so 40 MP is about 200 MB).
     */
    public int $maxPixels = 40_000_000;

    /**
     * Longest side the processed original is kept at; a larger upload is
     * scaled down before it is turned upright, so GD never holds two
     * full-size copies. 0 keeps the original at its own size (fine for
     * uploads by staff; set it for uploads by the public).
     */
    public int $originalMaxSide = 0;

    /**
     * Rendition widths. An image narrower than one gets a rendition at its
     * own width instead; nothing is upscaled.
     *
     * @var list<int>
     */
    public array $widths = [320, 640, 1280];

    public int $jpegQuality = 82;
    public int $webpQuality = 80;

    /**
     * Quality of the processed original.
     */
    public int $originalQuality = 92;
}
