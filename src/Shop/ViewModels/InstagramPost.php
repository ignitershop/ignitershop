<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * One tile of the Instagram section: the picture and the post it opens.
 */
final readonly class InstagramPost
{
    /**
     * @param string $imageUrl absolute URL of the picture
     * @param string $url      the post on Instagram
     * @param string $alt      describes the picture, may be empty
     */
    public function __construct(
        public string $imageUrl,
        public string $url,
        public string $alt = '',
    ) {
    }
}
