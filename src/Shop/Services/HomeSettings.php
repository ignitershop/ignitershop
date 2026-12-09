<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

/**
 * Content of the home page, set in Settings › Home page and stored by
 * codeigniter4/settings under `Home` (IgniterShop\Shop\Config\Home holds the
 * defaults).
 *
 * @internal
 */
final class HomeSettings extends ContentSettings
{
    public const string GROUP = 'Home';
    public const string LANG  = 'Shop.homeAdmin';

    /**
     * See ContentSettings::FIELDS; `bandItems` holds one item per line,
     * `instagramPosts` `image | https URL` lines.
     *
     * @var array<string, array{0: string, 1: string, 2: int}>
     */
    public const array FIELDS = [
        'heroEyebrow'        => ['hero', 'text', 60],
        'heroTitle'          => ['hero', 'text', 80],
        'heroAccent'         => ['hero', 'text', 40],
        'heroText'           => ['hero', 'textarea', 300],
        'heroPrimaryLabel'   => ['hero', 'text', 40],
        'heroPrimaryUrl'     => ['hero', 'url', 255],
        'heroSecondaryLabel' => ['hero', 'text', 40],
        'heroSecondaryUrl'   => ['hero', 'url', 255],
        'heroImage1'         => ['photos', 'image', 255],
        'heroImage1Alt'      => ['photos', 'text', 120],
        'heroImage2'         => ['photos', 'image', 255],
        'heroImage2Alt'      => ['photos', 'text', 120],
        'heroSticker'        => ['photos', 'text', 40],
        'statValue'          => ['photos', 'text', 20],
        'statText'           => ['photos', 'textarea', 160],
        'bandItems'          => ['band', 'lines', 600],
        'featuredTitle'      => ['featured', 'text', 60],
        'promo1Eyebrow'      => ['promo1', 'text', 40],
        'promo1Title'        => ['promo1', 'text', 80],
        'promo1Text'         => ['promo1', 'textarea', 300],
        'promo1Label'        => ['promo1', 'text', 40],
        'promo1Url'          => ['promo1', 'url', 255],
        'promo2Eyebrow'      => ['promo2', 'text', 40],
        'promo2Title'        => ['promo2', 'text', 80],
        'promo2Text'         => ['promo2', 'textarea', 300],
        'promo2Label'        => ['promo2', 'text', 40],
        'promo2Url'          => ['promo2', 'url', 255],
        'instagramUrl'       => ['instagram', 'url', 255],
        'instagramPosts'     => ['instagram', 'lines', 4000],
    ];

    /**
     * See ContentSettings::COLUMNS.
     *
     * @var array<string, array<string, string>>
     */
    public const array COLUMNS = [
        'bandItems'      => ['label' => 'text'],
        'instagramPosts' => ['image' => 'image', 'url' => 'https'],
    ];

    /**
     * Instagram posts of the manual feed, from `image | URL` lines. Lines
     * with a picture outside public/ or a link that is not https are left out.
     *
     * @return list<array{image: string, url: string}>
     */
    public static function parsePosts(string $lines): array
    {
        $posts = [];

        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $parts = array_map(trim(...), explode('|', $line));

            if (count($parts) !== 2) {
                continue;
            }

            [$image, $url] = $parts;
            $image         = ltrim($image, '/');

            if (preg_match(self::IMAGE_PATTERN, $image) === 1 && str_starts_with($url, 'https://') && preg_match(self::URL_PATTERN, $url) === 1) {
                $posts[] = ['image' => $image, 'url' => $url];
            }
        }

        return $posts;
    }
}
