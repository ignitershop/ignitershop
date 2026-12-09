<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

/**
 * The favicon links of the storefront and the admin. An installation puts
 * its own `favicon.svg` into public/ (with `favicon.ico` and, if it has
 * one, `apple-touch-icon.png` next to it); without it, the IgniterShop
 * icons are used (assets/brand/ignitershop, IgniterShopAssetsPublisher).
 */
final readonly class Favicon
{
    /**
     * Where IgniterShopAssetsPublisher puts the IgniterShop icons, under public/.
     */
    public const string PLATFORM_PATH = 'assets/brand/ignitershop/';

    /**
     * @param string $publicPath the installation's public/ folder
     */
    public function __construct(private string $publicPath = FCPATH)
    {
    }

    /**
     * The <link> tags for the <head>.
     */
    public function tags(): string
    {
        $tags = '';

        foreach ($this->links() as $link) {
            $tags .= '<link rel="' . esc($link['rel']) . '" href="' . esc(base_url($link['href'])) . '"'
                . (isset($link['type']) ? ' type="' . esc($link['type']) . '"' : '')
                . (isset($link['sizes']) ? ' sizes="' . esc($link['sizes']) . '"' : '')
                . ">\n";
        }

        return $tags;
    }

    /**
     * The icons as paths under public/: the installation's own when it has
     * a favicon.svg, else the IgniterShop set (the .ico for browsers
     * without SVG icons, the SVG switching with the colour scheme, the
     * home screen icon).
     *
     * @return list<array{rel: string, href: string, type?: string, sizes?: string}>
     */
    public function links(): array
    {
        if (! is_file($this->publicPath . 'favicon.svg')) {
            return [
                ['rel' => 'icon', 'href' => self::PLATFORM_PATH . 'favicon.ico', 'sizes' => '48x48'],
                ['rel' => 'icon', 'href' => self::PLATFORM_PATH . 'favicon.svg', 'type' => 'image/svg+xml'],
                ['rel' => 'apple-touch-icon', 'href' => self::PLATFORM_PATH . 'apple-touch-icon.png'],
            ];
        }

        // Browsers fetch the installation's /favicon.ico on their own
        $links = [['rel' => 'icon', 'href' => 'favicon.svg', 'type' => 'image/svg+xml']];

        if (is_file($this->publicPath . 'apple-touch-icon.png')) {
            $links[] = ['rel' => 'apple-touch-icon', 'href' => 'apple-touch-icon.png'];
        }

        return $links;
    }
}
