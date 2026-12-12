<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use IgniterShop\Mail\Config\Mail;
use IgniterShop\Settings\Services\SellerSettings;
use IgniterShop\Shop\Config\Home;
use IgniterShop\Shop\Libraries\CategoryUrl;
use IgniterShop\Shop\Services\HomeSettings;
use IgniterShop\Shop\Services\InstagramPosts;
use IgniterShop\Shop\Services\ShopSettings;
use IgniterShop\Shop\ViewModels\CategoryView;
use IgniterShop\Shop\ViewModels\HomeContent;
use IgniterShop\Shop\ViewModels\PageMeta;
use IgniterShop\Shop\ViewModels\ProductCard;
use IgniterShop\Shop\ViewModels\SiteJsonLd;

class HomeController extends ShopController
{
    public const int PRODUCT_COUNT = 12;

    public function index(): string
    {
        $categories = $this->catalog()->topCategories($this->locale());
        $products   = $this->catalog()->newestProducts($this->locale(), self::PRODUCT_COUNT);

        $homeTitle = trim((string) setting('Shop.homeTitle'));

        return $this->render('home', [
            'meta' => new PageMeta(
                $homeTitle !== '' ? $homeTitle : (string) setting('Shop.name'),
                $this->description(),
                url_to('home'),
                $this->localeUrls()->alternates('home', array_fill_keys($this->localeUrls()->locales(), [])),
                jsonLd: $this->jsonLd(),
                socialTitle: (string) setting('Shop.name'),
            ),
            'products' => $products,
            'home'     => $this->content($categories, $products),
        ]);
    }

    /**
     * Organization and WebSite data: the shop's name, the e-mail logo, the
     * seller's address and contact, the return policy, its Instagram
     * profile and the search box.
     *
     * @return list<string>
     */
    private function jsonLd(): array
    {
        $instagram = (new InstagramPosts(config(Home::class)))->profileUrl();

        return SiteJsonLd::blocks(
            (string) setting('Shop.name'),
            // The default language's URLs: one organization, whatever language the page is in
            site_url('/'),
            (new SellerSettings())->all(),
            $instagram === null ? [] : [$instagram],
            site_url('search'),
            config(Mail::class)->emailTheme()['logo'],
            ShopSettings::returnDays(),
            SellerSettings::homeCountry(),
        );
    }

    /**
     * The configured description, else a generic one with the shop name.
     */
    private function description(): string
    {
        $description = trim((string) setting('Shop.description'));

        return $description !== '' ? $description : lang('Shop.home.description', [(string) setting('Shop.name')]);
    }

    /**
     * Settings › Home page in the current language, with the defaults applied.
     *
     * @param list<CategoryView> $categories top categories
     * @param list<ProductCard>  $products   the newest own products
     */
    private function content(array $categories, array $products): HomeContent
    {
        $config   = config(Home::class);
        $settings = new HomeSettings();
        $shown    = $settings->isShown(...);
        $locale   = $this->locale();
        // The current language's text, else the default language's
        $text = static fn (string $field): string => $settings->value($field, $locale);

        // Each part has its own default: the URL is used without a label too.
        // The default target is all the shop's products (the search page
        // without a query), not whichever category happens to be first.
        $primaryUrl   = $text('heroPrimaryUrl');
        $primaryLabel = $text('heroPrimaryLabel');
        $primary      = [
            'label' => $primaryLabel !== '' ? $primaryLabel : lang('Shop.home.shopNow'),
            'url'   => $primaryUrl !== '' ? $this->link($primaryUrl) : url_to('search'),
        ];

        $secondary = null;

        if ($text('heroSecondaryLabel') !== '' && $text('heroSecondaryUrl') !== '') {
            $secondary = ['label' => $text('heroSecondaryLabel'), 'url' => $this->link($text('heroSecondaryUrl'))];
        } elseif ($text('heroSecondaryLabel') === '') {
            $secondary = $this->defaultSecondary($config);
        }

        $photos = [];

        foreach ([1, 2] as $number) {
            $path     = ltrim($text('heroImage' . $number), '/');
            $photos[] = [
                'url' => $path !== '' && is_file(FCPATH . $path) ? base_url($path) : null,
                'alt' => $text('heroImage' . $number . 'Alt'),
            ];
        }

        $slides = [];

        foreach ($products as $card) {
            if ($card->image === null || count($slides) >= max(0, $config->heroSlides)) {
                continue;
            }

            $slides[] = [
                'href'  => url_to('shop-product', $card->slug),
                'title' => $card->name,
                'price' => $card->priceVaries ? lang('Shop.price.from', [format_money($card->price->priceGross)]) : format_money($card->price->priceGross),
                'image' => $card->image,
                'src'   => null,
                'alt'   => $card->image->alt,
            ];
        }

        if ($slides === [] && $shown('photos')) {
            foreach ($photos as $photo) {
                $slides[] = ['href' => null, 'title' => '', 'price' => '', 'image' => null, 'src' => $photo['url'], 'alt' => $photo['alt']];
            }
        }

        $band = [];

        foreach (preg_split('/\R/', $shown('band') ? $text('bandItems') : '') ?: [] as $item) {
            if (trim($item) !== '') {
                $band[] = ['label' => trim($item), 'url' => null];
            }
        }

        if ($band === [] && $shown('band')) {
            foreach ($categories as $category) {
                $band[] = ['label' => $category->name, 'url' => CategoryUrl::for($category)];
            }
        }

        $promos = [];

        foreach ([1, 2] as $number) {
            $prefix = 'promo' . $number;

            if ($text($prefix . 'Title') !== '' && $shown($prefix)) {
                $promos[] = [
                    'eyebrow' => $text($prefix . 'Eyebrow'),
                    'title'   => $text($prefix . 'Title'),
                    'text'    => $text($prefix . 'Text'),
                    'label'   => $text($prefix . 'Label'),
                    'url'     => $text($prefix . 'Url') === '' ? null : $this->link($text($prefix . 'Url')),
                ];
            }
        }

        $instagram = new InstagramPosts($config);

        return new HomeContent(
            eyebrow: $text('heroEyebrow'),
            title: $text('heroTitle') !== '' ? $text('heroTitle') : (string) setting('Shop.name'),
            accent: $text('heroAccent'),
            text: $text('heroText') !== '' ? $text('heroText') : trim((string) setting('Shop.description')),
            primary: $primary,
            secondary: $secondary,
            photos: $photos,
            slides: $slides,
            slideInterval: max(0, $config->heroSlideSeconds) * 1000,
            sticker: $shown('photos') ? $text('heroSticker') : '',
            statValue: $shown('photos') ? $text('statValue') : '',
            statText: $text('statText'),
            band: $band,
            featuredTitle: $text('featuredTitle') !== '' ? $text('featuredTitle') : lang('Shop.home.newest'),
            promos: $promos,
            instagramUrl: $shown('instagram') ? $instagram->profileUrl() : null,
            instagramHandle: $instagram->handle(),
            posts: $shown('instagram') ? $instagram->latest() : [],
            instagramCount: $instagram->count(),
            showHero: $shown('hero'),
            showFeatured: $shown('featured'),
        );
    }

    /**
     * A path on this site becomes an absolute URL; https URLs stay.
     */
    private function link(string $url): string
    {
        return str_starts_with($url, '/') ? site_url(ltrim($url, '/')) : $url;
    }

    /**
     * Home::$heroSecondaryDefault as a button, when its route exists.
     *
     * @return array{label: string, url: string}|null
     */
    private function defaultSecondary(Home $config): ?array
    {
        $route = $config->heroSecondaryDefault['route'] ?? '';
        $label = $config->heroSecondaryDefault['label'] ?? '';

        if ($route === '' || $label === '' || ! is_string(route_to($route))) {
            return null;
        }

        return ['label' => lang($label), 'url' => url_to($route)];
    }
}
