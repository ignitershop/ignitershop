<?php

declare(strict_types=1);

namespace IgniterShop\Feeds\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Core\Config\Currency;
use IgniterShop\Feeds\Drivers\GoogleMerchantFeed;

/**
 * Product feeds for comparison and shopping sites. Every property can be
 * overridden in `.env` as `feeds.<property>`, a feed's entry as
 * `feeds.feeds.<id>.<key>`:
 *
 *     feeds.feeds.google.enabled = false
 *     feeds.feeds.google.token   = 'a-long-random-string'
 *
 * A domain, a country pack or an installation adds a feed format from its
 * Registrar (the entries are keyed, so their order does not matter):
 *
 *     public static function Feeds(): array
 *     {
 *         return ['feeds' => ['meta' => ['class' => MetaCatalogFeed::class, 'enabled' => true, 'token' => '']]];
 *     }
 */
class Feeds extends BaseConfig
{
    /**
     * The feeds, served at `feeds/<id>.xml`. The id is lowercase letters,
     * digits and dashes.
     *
     * - class:   the driver (a FeedInterface), created without constructor
     *            arguments
     * - enabled: a disabled feed answers 404 and is not generated
     * - token:   when set, the URL needs `?token=<token>`, so only the
     *            site it was registered with can read the feed
     *
     * @var array<string, array{class: class-string, enabled: bool, token: string}>
     */
    public array $feeds = [
        'google' => [
            'class'   => GoogleMerchantFeed::class,
            'enabled' => true,
            'token'   => '',
        ],
    ];

    /**
     * Seconds a generated feed is served from the cache. An older file is
     * regenerated on the next request; `feeds:generate` (hourly, see
     * app/Config/Tasks.php) keeps it fresh in between.
     */
    public int $maxAge = 3600;

    /**
     * Where generated feeds and their statistics are kept.
     */
    public string $cachePath = WRITEPATH . 'cache/feeds/';

    /**
     * Brand of the products (`g:brand` and its equivalent in other formats). Empty: the
     * shop name (`shop.name`).
     */
    public string $brand = '';

    /**
     * ISO 4217 currency of the prices.
     */
    public string $currency = '';

    /**
     * Locale of the texts and product URLs. Empty: the default locale.
     */
    public string $locale = '';

    /**
     * Option codes whose value is the colour of a variant (`g:color`).
     *
     * @var list<string>
     */
    public array $colourOptions = ['colour', 'color'];

    /**
     * Days until a variant on backorder ships (`FeedItem::$deliveryDays`,
     * Google's availability_date). In-stock variants ship within 0 days; a
     * made-to-order variant uses its own lead time when it has one.
     */
    public int $backorderDays = 14;

    /**
     * Products read from the database at a time.
     */
    public int $batchSize = 200;

    /**
     * Skipped variants listed by SKU per reason in the admin.
     */
    public int $skippedExamples = 20;

    /**
     * An empty currency means the shop's (IgniterShop\Core\Config\Currency).
     */
    public function __construct()
    {
        parent::__construct();

        if (trim($this->currency) === '') {
            $this->currency = config(Currency::class)->code;
        }
    }
}
