<?php

declare(strict_types=1);

namespace IgniterShop\Shop\ViewModels;

/**
 * Everything the home page shows besides the products, with the defaults
 * already applied (HomeController). Empty strings and nulls hide a block.
 *
 * @internal
 */
final readonly class HomeContent
{
    /**
     * @param array{label: string, url: string}|null                                                                             $primary       main hero button
     * @param array{label: string, url: string}|null                                                                             $secondary     second hero button
     * @param list<array{url: string|null, alt: string}>                                                                         $photos        hero photos; url null: a placeholder
     * @param list<array{href: string|null, title: string, price: string, image: ImageView|null, src: string|null, alt: string}> $slides        the hero slideshow: the newest own products with a photo, else the photos
     * @param int                                                                                                                $slideInterval milliseconds per slide, 0: no automatic change
     * @param list<array{label: string, url: string|null}>                                                                       $band          items of the running band
     * @param list<array{eyebrow: string, title: string, text: string, label: string, url: string|null}>                         $promos
     * @param list<InstagramPost>                                                                                                $posts         Instagram tiles; fewer than $instagramCount: placeholders fill up
     * @param bool                                                                                                               $showHero      false: the hero (title, text, slideshow) is hidden
     * @param bool                                                                                                               $showFeatured  false: the newest products are hidden
     */
    public function __construct(
        public string $eyebrow,
        public string $title,
        public string $accent,
        public string $text,
        public ?array $primary,
        public ?array $secondary,
        public array $photos,
        public array $slides,
        public int $slideInterval,
        public string $sticker,
        public string $statValue,
        public string $statText,
        public array $band,
        public string $featuredTitle,
        public array $promos,
        public ?string $instagramUrl,
        public string $instagramHandle,
        public array $posts,
        public int $instagramCount,
        public bool $showHero = true,
        public bool $showFeatured = true,
    ) {
    }

    /**
     * How many times the items are listed in one track of the running band.
     */
    public function bandRepeats(): int
    {
        return MarqueeBand::repeats($this->band);
    }
}
