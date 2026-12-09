<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Shop\Contracts\InstagramFeedInterface;
use IgniterShop\Shop\Libraries\ManualInstagramFeed;

/**
 * Content of the storefront home page, edited in Settings › Home page and
 * stored by codeigniter4/settings under `Home` (read with
 * setting('Home.heroTitle')). These are the defaults until then; .env can
 * override them (`home.heroTitle`). An empty text hides its block or falls
 * back to something generic (the shop name, the top categories).
 */
class Home extends BaseConfig
{
    /**
     * Small stamp above the hero title, e.g. where and since when.
     */
    public string $heroEyebrow = '';

    /**
     * Hero title. Empty: the shop name.
     */
    public string $heroTitle = '';

    /**
     * Words after the title in the accent colour, e.g. the last word.
     */
    public string $heroAccent = '';

    /**
     * Text beside the title. Empty: the shop description.
     */
    public string $heroText = '';

    /**
     * Main button. Empty label: "Shop now" to the first top category.
     */
    public string $heroPrimaryLabel = '';

    public string $heroPrimaryUrl = '';

    /**
     * Second button. Empty label: heroSecondaryDefault, when it is set.
     */
    public string $heroSecondaryLabel = '';

    public string $heroSecondaryUrl = '';

    /**
     * The second button while its label is left empty: a named storefront
     * route and the language key of its label, set by the package that
     * owns the page (`['route' => 'gift-cards', 'label' => 'GiftCards.home.button']`).
     * Empty, or a route that does not exist: no second button.
     *
     * @var array{route?: string, label?: string}
     */
    public array $heroSecondaryDefault = [];

    /**
     * Two photos under the hero: paths under public/ with their alt text.
     * Without a path a placeholder shows the alt text.
     */
    public string $heroImage1 = '';

    public string $heroImage1Alt = '';
    public string $heroImage2    = '';
    public string $heroImage2Alt = '';

    /**
     * The hero slideshow shows the newest products that have a photo (the
     * same products as the home page row, so none only for businesses),
     * at most this many. Without such products it shows the two photos.
     */
    public int $heroSlides = 5;

    /**
     * Seconds each slide stays before the next one fades in. 0: no
     * automatic change (the arrows and dots still work).
     */
    public int $heroSlideSeconds = 5;

    /**
     * Round sticker on the slideshow, e.g. a free shipping threshold.
     */
    public string $heroSticker = '';

    /**
     * Dark tile beside the photos: a big value ("3 days") and a sentence.
     */
    public string $statValue = '';

    public string $statText = '';

    /**
     * The running band under the hero, one item per line. Empty: the top
     * categories, linked.
     */
    public string $bandItems = '';

    /**
     * Title of the newest products section. Empty: "New in".
     */
    public string $featuredTitle = '';

    /**
     * Two promo tiles under the products (e.g. a service and an offer for
     * businesses). A tile without a title is not shown.
     */
    public string $promo1Eyebrow = '';

    public string $promo1Title   = '';
    public string $promo1Text    = '';
    public string $promo1Label   = '';
    public string $promo1Url     = '';
    public string $promo2Eyebrow = '';
    public string $promo2Title   = '';
    public string $promo2Text    = '';
    public string $promo2Label   = '';
    public string $promo2Url     = '';

    /**
     * Instagram profile URL. Empty: no Instagram section.
     */
    public string $instagramUrl = '';

    /**
     * Posts of the default feed (ManualInstagramFeed), one per line:
     * `image path under public/ | post URL`.
     */
    public string $instagramPosts = '';

    /**
     * Tiles in the Instagram section.
     */
    public int $instagramCount = 6;

    /**
     * Where the Instagram posts come from. Swap for a class reading the
     * Instagram API; it gets this config.
     *
     * @var class-string<InstagramFeedInterface>
     */
    public string $instagramFeed = ManualInstagramFeed::class;

    /**
     * Sections hidden from the page (Settings › Home page, "Show on the
     * site"): keys of HomeSettings::FIELDS sections, e.g. `['promo2']`.
     *
     * @var list<string>
     */
    public array $hidden = [];
}
