<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Services;

/**
 * The about page, set in Settings › About us and stored by
 * codeigniter4/settings under `About` (IgniterShop\Shop\Config\About holds the
 * defaults). Without a title the page does not exist (404).
 *
 * @internal
 */
final class AboutSettings extends ContentSettings
{
    public const string GROUP = 'About';
    public const string LANG  = 'Shop.aboutAdmin';

    /**
     * See ContentSettings::FIELDS. `steps` holds `title | text` lines,
     * `stats` `value | label` lines,
     * `people` `name | role | phone | photo` lines (phone and photo may be empty).
     *
     * @var array<string, array{0: string, 1: string, 2: int}>
     */
    public const array FIELDS = [
        'eyebrow'         => ['intro', 'text', 60],
        'title'           => ['intro', 'text', 160],
        'accent'          => ['intro', 'text', 60],
        'text'            => ['intro', 'textarea', 3000],
        'photo'           => ['intro', 'image', 255],
        'photoAlt'        => ['intro', 'text', 120],
        'stepsTitle'      => ['story', 'text', 100],
        'steps'           => ['story', 'lines', 1200],
        'signature'       => ['story', 'text', 100],
        'stats'           => ['facts', 'lines', 600],
        'people'          => ['facts', 'lines', 1500],
        'ctaTitle'        => ['cta', 'text', 100],
        'ctaText'         => ['cta', 'textarea', 300],
        'ctaLabel'        => ['cta', 'text', 40],
        'ctaUrl'          => ['cta', 'url', 255],
        'metaDescription' => ['cta', 'textarea', 160],
    ];

    /**
     * The introduction holds the title, which makes the page: an about page
     * without it is a 404.
     *
     * @var list<string>
     */
    public const array ALWAYS_SHOWN = ['intro'];

    /**
     * See ContentSettings::COLUMNS.
     *
     * @var array<string, array<string, string>>
     */
    public const array COLUMNS = [
        'steps'  => ['title' => 'text', 'text' => 'text'],
        'stats'  => ['value' => 'text', 'label' => 'text'],
        'people' => ['name' => 'text', 'role' => 'text', 'phone' => 'text', 'photo' => 'image'],
    ];
}
