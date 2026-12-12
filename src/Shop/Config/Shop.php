<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Shop\Contracts\ProductRatingProviderInterface;
use IgniterShop\Shop\Contracts\SitemapProviderInterface;
use IgniterShop\Shop\Libraries\CatalogSitemapProvider;

class Shop extends BaseConfig
{
    /**
     * Name of the shop: storefront header, page metadata (og:site_name),
     * home page title, e-mails, error pages, the admin and the product
     * brand in feeds. The admin sets it in Settings › Shop; this is the
     * default until then (`shop.name` in .env). Read it with
     * setting('Shop.name').
     */
    public string $name = 'My Shop';

    /**
     * Meta description of the home page, set in Settings › Shop (default:
     * `shop.description` in .env). Empty: a generic sentence with the shop
     * name.
     */
    public string $description = '';

    /**
     * Title of the home page (the browser tab and the search result), set
     * in Settings › Shop, e.g. "Handmade gifts | My Shop". Empty: the shop
     * name alone.
     */
    public string $homeTitle = '';

    /**
     * Days a customer may return goods, as the search engines are told
     * (schema.org `hasMerchantReturnPolicy`), set in Settings › Shop.
     * 0 (e.g. `shop.returnDays = 0` in .env) announces no policy. Products
     * flagged "made to measure" are announced as not returnable, when the
     * seller's country is set.
     */
    public int $returnDays = 14;

    /**
     * Logo in the storefront header: a path under public/, e.g.
     * `assets/brand/logo.svg` (`shop.logo` in .env). Empty: the name is
     * shown as text. The logo should read well on the dark header band.
     */
    public string $logo = '';

    /**
     * Default share picture: a path under public/ (JPEG or PNG, usually
     * 1200 x 630; WebP works but some apps do not show it), set in Settings ›
     * Shop. It is the og:image of every storefront page without a picture of
     * its own (home page, about page, search, pages, categories and products
     * without an image). Empty: those pages send none.
     */
    public string $shareImage = '';

    /**
     * Shipping and returns in a sentence or two, shown under every product
     * (Settings › Shop), e.g. delivery times, prices and the return period.
     * Empty: not shown.
     */
    public string $deliveryNote = '';

    /**
     * Intrinsic size of the logo in pixels, so the header does not jump
     * while it loads. The header scales it to its height.
     */
    public int $logoWidth = 160;

    public int $logoHeight = 40;

    /**
     * Classes that add URLs to sitemap.xml. Another domain appends its own
     * from its Config/Registrar.php:
     *
     *     public static function Shop(): array
     *     {
     *         return ['sitemapProviders' => [['class' => PagesSitemapProvider::class, 'order' => 30]]];
     *     }
     *
     * The list is appended to, not replaced (Registrar array_merge), and
     * written out by `order` (lower first, 100 when left out or when the
     * entry is just the class name).
     *
     * @var list<array{class: class-string<SitemapProviderInterface>, order?: int}|class-string<SitemapProviderInterface>>
     */
    public array $sitemapProviders = [
        ['class' => CatalogSitemapProvider::class, 'order' => 10],
    ];

    /**
     * Seconds sitemap.xml is cached for.
     */
    public int $sitemapCacheTtl = 900;

    /**
     * Where product ratings come from (stars on cards and the product
     * page, schema.org aggregateRating), added by a domain's Registrar the
     * same way as sitemapProviders. The first one wins; with none the
     * storefront shows no ratings.
     *
     * @var list<class-string<ProductRatingProviderInterface>>
     */
    public array $ratingProviders = [];

    /**
     * A product added within this many days gets the "New" sticker on its
     * card, unless it has its own badge or is made to order. 0: never.
     */
    public int $newBadgeDays = 30;

    /**
     * Published reviews put into the product's JSON-LD.
     */
    public int $jsonLdReviews = 5;
}
