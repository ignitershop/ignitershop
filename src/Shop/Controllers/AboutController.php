<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use IgniterShop\Core\Libraries\PhoneLink;
use IgniterShop\Shop\Config\Home;
use IgniterShop\Shop\Services\AboutSettings;
use IgniterShop\Shop\Services\InstagramPosts;
use IgniterShop\Shop\ViewModels\PageMeta;

/**
 * The about page, from Settings › About us. A 404 until it has a title.
 */
class AboutController extends ShopController
{
    public function index(): string
    {
        $settings = new AboutSettings();
        $locale   = $this->locale();
        // The current language's text, else the default language's
        $text  = static fn (string $field): string => $settings->value($field, $locale);
        $title = $text('title');
        $shown = $settings->isShown(...);

        if ($title === '') {
            throw PageNotFoundException::forPageNotFound();
        }

        $paragraphs = array_values(array_filter(array_map(trim(...), preg_split('/\R{2,}/', $text('text')) ?: []), static fn (string $p): bool => $p !== ''));
        $photo      = ltrim($text('photo'), '/');
        $people     = [];

        foreach (AboutSettings::splitLines($shown('facts') ? $text('people') : '', 4) as [$name, $role, $phone, $picture]) {
            $picture  = ltrim($picture, '/');
            $people[] = [
                'name'      => $name,
                'role'      => $role,
                'phone'     => $phone,
                'phoneHref' => PhoneLink::number($phone),
                'photo'     => $picture !== '' && preg_match(AboutSettings::IMAGE_PATTERN, $picture) === 1 && is_file(FCPATH . $picture) ? base_url($picture) : null,
            ];
        }

        $instagram = new InstagramPosts(config(Home::class));

        $description = $text('metaDescription') !== '' ? $text('metaDescription') : mb_strimwidth($paragraphs[0] ?? $title, 0, 160, '…');
        $ctaUrl      = $text('ctaUrl');

        return $this->render('about', [
            'meta' => new PageMeta(
                $title . ($text('accent') !== '' ? ' ' . $text('accent') : '') . ' | ' . setting('Shop.name'),
                $description,
                url_to('about'),
                $this->localeUrls()->alternates('about', array_fill_keys($this->localeUrls()->locales(), [])),
            ),
            'eyebrow'    => $text('eyebrow'),
            'title'      => $title,
            'accent'     => $text('accent'),
            'paragraphs' => $paragraphs,
            'photo'      => $photo !== '' && is_file(FCPATH . $photo) ? base_url($photo) : null,
            'photoAlt'   => $text('photoAlt'),
            'stepsTitle' => $text('stepsTitle'),
            'steps'      => $shown('story') ? AboutSettings::splitLines($text('steps'), 2) : [],
            'signature'  => $shown('story') ? $text('signature') : '',
            'instagram'  => $instagram->profileUrl() === null || ! $shown('story') ? null : [
                'url'    => $instagram->profileUrl(),
                'handle' => $instagram->handle(),
                'posts'  => $instagram->latest(),
            ],
            'stats'  => $shown('facts') ? AboutSettings::splitLines($text('stats'), 2) : [],
            'people' => $people,
            'cta'    => $text('ctaTitle') === '' || ! $shown('cta') ? null : [
                'title' => $text('ctaTitle'),
                'text'  => $text('ctaText'),
                'label' => $text('ctaLabel'),
                'url'   => $ctaUrl === '' ? null : (str_starts_with($ctaUrl, '/') ? site_url(ltrim($ctaUrl, '/')) : $ctaUrl),
            ],
        ]);
    }
}
