<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

/**
 * The shop's default share picture (Settings › Shop, `Shop.shareImage`): the
 * og:image of a page that has no picture of its own. A path under public/,
 * made an absolute URL, with the file's own size.
 *
 * @internal
 */
final class ShareImage
{
    /**
     * @return array{url: string, width: int, height: int, alt: string}|null null when none is set or the file is gone
     */
    public static function default(): ?array
    {
        $path = ltrim(trim((string) setting('Shop.shareImage')), '/');

        if ($path === '' || ! is_file(FCPATH . $path)) {
            return null;
        }

        $size = getimagesize(FCPATH . $path);

        if ($size === false) {
            return null;
        }

        return ['url' => base_url($path), 'width' => $size[0], 'height' => $size[1], 'alt' => (string) setting('Shop.name')];
    }
}
