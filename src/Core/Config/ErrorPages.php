<?php

declare(strict_types=1);

namespace IgniterShop\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * The look of the 404 and the production 500 page (Views/errors/html/_page).
 *
 * The page cannot use the storefront's stylesheet (it must not depend on
 * anything that may be what failed), so a themed shop sets the few values it
 * needs here, usually the colours and the font of its theme. A value that is
 * not a hex colour or a plain font stack falls back to the default. The
 * logo is `Config\Shop::$logo`.
 */
class ErrorPages extends BaseConfig
{
    /**
     * What the page looks like when nothing is set, or a value is invalid.
     */
    public const DEFAULTS = [
        'background' => '#ffffff',
        'text'       => '#1c1917',
        'muted'      => '#57534e',
        'accent'     => '#1c1917',
        'buttonText' => '#ffffff',
        'font'       => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
    ];

    /**
     * Page background, a hex colour (`#abc` or `#aabbcc`).
     */
    public string $backgroundColor = self::DEFAULTS['background'];

    /**
     * Colour of the title and the shop name, a hex colour.
     */
    public string $textColor = self::DEFAULTS['text'];

    /**
     * Colour of the message and the status code, a hex colour.
     */
    public string $mutedColor = self::DEFAULTS['muted'];

    /**
     * Background of the "Back to the home page" button, a hex colour.
     */
    public string $accentColor = self::DEFAULTS['accent'];

    /**
     * Text colour of the button, a hex colour.
     */
    public string $buttonTextColor = self::DEFAULTS['buttonText'];

    /**
     * Font stack: names separated by commas, names with spaces in single or
     * double quotes, at most 200 characters. Web-safe fonts only (the page loads
     * nothing). Empty: the system font.
     */
    public string $font = '';

    /**
     * The values as they go into the page's style block, every one checked.
     *
     * @return array{background: string, text: string, muted: string, accent: string, buttonText: string, font: string}
     */
    public function theme(): array
    {
        return [
            'background' => $this->hex($this->backgroundColor, self::DEFAULTS['background']),
            'text'       => $this->hex($this->textColor, self::DEFAULTS['text']),
            'muted'      => $this->hex($this->mutedColor, self::DEFAULTS['muted']),
            'accent'     => $this->hex($this->accentColor, self::DEFAULTS['accent']),
            'buttonText' => $this->hex($this->buttonTextColor, self::DEFAULTS['buttonText']),
            'font'       => $this->fontStack($this->font, self::DEFAULTS['font']),
        ];
    }

    /**
     * The logo path when it is one the storefront accepts (Settings › Shop):
     * a picture under public/, no `..`, a known extension; else ''.
     * The same rule as IgniterShop\Shop\Services\ShopSettings::RULES['logo'].
     */
    public static function logoPath(string $path): string
    {
        $path = trim($path);

        if (str_starts_with($path, '//')) {
            return '';
        }

        $path = ltrim($path, '/');

        return preg_match('/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(png|svg|webp|jpe?g)\z/i', $path) === 1 && strlen($path) <= 255 ? $path : '';
    }

    private function hex(string $value, string $default): string
    {
        return preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $value) === 1 ? $value : $default;
    }

    private function fontStack(string $value, string $default): string
    {
        $value = trim($value);
        $name  = '(?:[\\w -]+|\'[\\w -]+\'|"[\\w -]+")';

        return $value !== '' && strlen($value) <= 200 && preg_match('/\A' . $name . '(?:\s*,\s*' . $name . ')*\z/', $value) === 1 ? $value : $default;
    }
}
