<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use IgniterShop\Shop\Services\ShopSettings;

/**
 * The shop's default share picture (Settings › Shop, `Shop.shareImage`): the
 * og:image of a page that has no picture of its own. A path under public/,
 * made an absolute URL, with the file's own size.
 *
 * The file is read once and remembered: in a static for the rest of the
 * request, and in the cache (a key derived from the path, cleared when the
 * shop's settings are saved), so a page does not touch the disk for it.
 *
 * @internal
 */
final class ShareImage
{
    private const string CACHE_PREFIX = 'shop_share_image_';

    /**
     * @var array{path: string, picture: array{url: string, width: int, height: int}|null}|null
     */
    private static ?array $memo = null;

    /**
     * @return array{url: string, width: int, height: int, alt: string}|null null when none is set, the path is not
     *                                                                       a picture path under public/, or the
     *                                                                       file is gone or not a readable picture
     */
    public static function default(): ?array
    {
        $path = self::path();

        if ($path === '') {
            return null;
        }

        if (self::$memo === null || self::$memo['path'] !== $path) {
            self::$memo = ['path' => $path, 'picture' => self::load($path)];
        }

        $picture = self::$memo['picture'];

        return $picture === null ? null : [...$picture, 'alt' => (string) setting('Shop.name')];
    }

    /**
     * Drops what was remembered (also called when the settings are saved).
     */
    public static function forget(): void
    {
        $path = self::path();

        if ($path !== '') {
            cache()->delete(self::cacheKey($path));
        }

        self::$memo = null;
    }

    /**
     * The stored path, when it is a valid share image path (the rule of the
     * settings form, so a hand-edited value cannot point outside public/).
     */
    private static function path(): string
    {
        $path = ltrim(trim((string) setting('Shop.shareImage')), '/');

        return preg_match(ShopSettings::SHARE_IMAGE_PATTERN, $path) === 1 ? $path : '';
    }

    /**
     * @return array{url: string, width: int, height: int}|null
     */
    private static function load(string $path): ?array
    {
        $key    = self::cacheKey($path);
        $cached = cache($key);

        if (is_array($cached) && isset($cached['url'], $cached['width'], $cached['height'])) {
            return ['url' => (string) $cached['url'], 'width' => (int) $cached['width'], 'height' => (int) $cached['height']];
        }

        if (! is_file(FCPATH . $path)) {
            return null;
        }

        // A corrupt or non-picture file gives false (and a warning)
        $size = @getimagesize(FCPATH . $path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        $picture = ['url' => base_url($path), 'width' => $size[0], 'height' => $size[1]];

        // Only a found picture is cached: a file that arrives later is picked up
        cache()->save($key, $picture, 0);

        return $picture;
    }

    private static function cacheKey(string $path): string
    {
        return self::CACHE_PREFIX . md5($path);
    }
}
