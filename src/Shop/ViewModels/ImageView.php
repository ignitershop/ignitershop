<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * A product photo as the storefront renders it: a <picture> with a WebP
 * and a JPEG srcset, and the size of the largest rendition so the browser
 * reserves the space before it loads.
 */
final readonly class ImageView
{
    /**
     * @param string      $jpegSrcset "url 320w, url 640w, …"
     * @param string|null $webpSrcset null when the image has no WebP renditions
     * @param string      $src        a mid-sized JPEG, for browsers without srcset
     * @param string      $largest    the largest JPEG, absolute (og:image, JSON-LD, full view)
     * @param string      $thumbnail  the smallest JPEG
     * @param string|null $badge      a short label the storefront shows on the image (a rendering, an
     *                                AI-edited photo); null for a plain photo
     * @param string|null $badgeHint  what the badge means, in a sentence
     */
    public function __construct(
        public int $id,
        public string $alt,
        public int $width,
        public int $height,
        public ?int $variantId,
        public string $jpegSrcset,
        public ?string $webpSrcset,
        public string $src,
        public string $largest,
        public string $thumbnail,
        public int $thumbnailWidth,
        public int $thumbnailHeight,
        public ?string $badge = null,
        public ?string $badgeHint = null,
    ) {
    }
}
