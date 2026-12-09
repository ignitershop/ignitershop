<?php

declare(strict_types=1);

use IgniterShop\Core\Bundles\FrontendBundle;
use IgniterShop\Core\Libraries\FrontendPublisher;

if (! function_exists('icon')) {
    /**
     * An inline Tabler icon (outline set), e.g. icon('shopping-cart').
     *
     * Inline SVG needs no request and no style, so it works under the CSP.
     * The icon is decorative (aria-hidden): the link or button around it
     * carries the text. An unknown name renders nothing, and so does an
     * icon the package does not ship while the installation lacks the
     * full set (npm-asset/tabler-icons).
     *
     * @param string $class Extra CSS classes next to `icon`
     */
    function icon(string $name, string $class = ''): string
    {
        /** @var array<string, string> $cache */
        static $cache = [];

        if (preg_match('/^[a-z0-9-]+$/', $name) !== 1) {
            return '';
        }

        if (! array_key_exists($name, $cache)) {
            // The published set (the full one when the installation has
            // it), else the icons the package ships, before `spark publish`
            $file = FrontendBundle::base() . 'tabler-icons/outline/' . $name . '.svg';

            if (! is_file($file)) {
                $file = FrontendPublisher::BUNDLED . '/tabler-icons/outline/' . $name . '.svg';
            }

            $svg = is_file($file) ? (string) file_get_contents($file) : '';

            // One line, without the package's own classes
            $svg = (string) preg_replace(['/\s+/', '/\sclass="[^"]*"/', '/>\s+</'], [' ', '', '><'], trim($svg));

            $cache[$name] = $svg;
        }

        if ($cache[$name] === '') {
            return '';
        }

        $classes = trim('icon ' . $class);

        return (string) preg_replace('/^<svg\b/', '<svg class="' . htmlspecialchars($classes, ENT_QUOTES) . '" aria-hidden="true" focusable="false"', $cache[$name], 1);
    }
}
