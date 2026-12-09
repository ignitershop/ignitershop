<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use IgniterShop\Catalog\Config\ProductImages;

/**
 * Which renditions a product image has and where they live.
 *
 * They follow from the stored path and width alone: for path "ab/ab12…"
 * and width 800 with the default widths these are ab/ab12…-320.jpg,
 * -640.jpg and -800.jpg (plus .webp when the image has WebP), under
 * ProductImages::$publicPath and served from ProductImages::$publicUrl.
 *
 * @internal
 */
final readonly class ImageRenditions
{
    public const string JPEG = 'jpg';
    public const string WEBP = 'webp';

    private ProductImages $config;

    public function __construct(?ProductImages $config = null)
    {
        $this->config = $config ?? config(ProductImages::class);
    }

    /**
     * Rendition widths of an image this wide, ascending: every configured
     * width below it, and its own width in place of the larger ones.
     *
     * @return list<int>
     */
    public function widths(int $originalWidth): array
    {
        if ($originalWidth <= 0) {
            return [];
        }

        $widths = array_map(static fn (int $width): int => min($width, $originalWidth), $this->config->widths);
        $widths = array_values(array_unique($widths));
        sort($widths);

        return $widths;
    }

    /**
     * Height of a rendition, keeping the original's aspect ratio.
     */
    public static function heightFor(int $width, int $originalWidth, int $originalHeight): int
    {
        if ($originalWidth <= 0) {
            return 0;
        }

        return max(1, (int) round($originalHeight * $width / $originalWidth));
    }

    /**
     * File of a rendition, relative to the public path or URL.
     */
    public static function file(string $path, int $width, string $format): string
    {
        return $path . '-' . $width . '.' . $format;
    }

    public function publicFile(string $path, int $width, string $format): string
    {
        return rtrim($this->config->publicPath, '/') . '/' . self::file($path, $width, $format);
    }

    /**
     * Absolute URL of a rendition.
     */
    public function url(string $path, int $width, string $format): string
    {
        return base_url(trim($this->config->publicUrl, '/') . '/' . self::file($path, $width, $format));
    }

    /**
     * `srcset` value: "…-320.jpg 320w, …-640.jpg 640w".
     */
    public function srcset(string $path, int $originalWidth, string $format): string
    {
        return implode(', ', array_map(
            fn (int $width): string => $this->url($path, $width, $format) . ' ' . $width . 'w',
            $this->widths($originalWidth),
        ));
    }

    /**
     * Every rendition file of an image, existing or not, for deleting.
     *
     * @return list<string>
     */
    public function publicFiles(string $path, int $originalWidth): array
    {
        $files = [];

        foreach ($this->widths($originalWidth) as $width) {
            $files[] = $this->publicFile($path, $width, self::JPEG);
            $files[] = $this->publicFile($path, $width, self::WEBP);
        }

        return $files;
    }
}
