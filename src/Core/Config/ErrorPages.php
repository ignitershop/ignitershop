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
 * logo is `Config\Shop::$logo`. Web fonts are the exception to "nothing
 * loaded": the shop's own static files, same origin, with the font stack as
 * the fallback when a file is missing.
 */
class ErrorPages extends BaseConfig
{
    /**
     * What the page looks like when nothing is set, or a value is invalid.
     */
    public const DEFAULTS = [
        'background'  => '#ffffff',
        'text'        => '#1c1917',
        'muted'       => '#57534e',
        'accent'      => '#1c1917',
        'buttonText'  => '#ffffff',
        'font'        => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'headingFont' => '',
        'headingCase' => 'none',
        'card'        => '',
        'border'      => '#e7e5e4',
        'radius'      => '.25rem',
        'shadow'      => '',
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
     * Colour of the message and the status code, a hex colour. Keep at least 4.5:1 against the background or the card.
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
     * Web fonts from the shop's own static files, written as `@font-face` with
     * `font-display: swap`. Each entry has `family` (a plain name), `weight`
     * (100 to 900, `normal` or `bold`, default `normal`), `style` (`normal` or
     * `italic`, default `normal`) and `url` (a font file under `public/`,
     * `.woff2`, `.woff`, `.ttf` or `.otf`, e.g.
     * `assets/vendor/fonts/pt-serif/pt-serif-latin-ext-400-normal.woff2`).
     * An invalid entry is skipped; a file that is missing leaves the font stack
     * to take over.
     *
     * @var list<array<string, mixed>>
     */
    public array $fonts = [];

    /**
     * Font stack of the status code and the title, like `$font`. Empty: the
     * body font. Name a family from `$fonts` first and a web-safe one last.
     */
    public string $headingFont = '';

    /**
     * Letter case of the status code and the title: `none` or `uppercase`.
     */
    public string $headingCase = self::DEFAULTS['headingCase'];

    /**
     * Background of the card around the message, a hex colour. Empty: no
     * card, the message sits on the page background.
     */
    public string $cardColor = self::DEFAULTS['card'];

    /**
     * Border colour of the card, a hex colour.
     */
    public string $borderColor = self::DEFAULTS['border'];

    /**
     * Corner radius of the button: a number with `px`, `rem` or `em`, or `0`.
     */
    public string $buttonRadius = self::DEFAULTS['radius'];

    /**
     * Colour of the button's offset shadow (`4px 4px 0 <colour>`), a hex
     * colour. Empty: no shadow.
     */
    public string $buttonShadowColor = self::DEFAULTS['shadow'];

    /**
     * The values as they go into the page's style block, every one checked.
     *
     * @return array{background: string, text: string, muted: string, accent: string, buttonText: string, font: string, headingFont: string, headingCase: string, card: string, border: string, radius: string, shadow: string, fontFaces: list<array{family: string, weight: string, style: string, url: string}>}
     */
    public function theme(): array
    {
        return [
            'background'  => $this->hex($this->backgroundColor, self::DEFAULTS['background']),
            'text'        => $this->hex($this->textColor, self::DEFAULTS['text']),
            'muted'       => $this->hex($this->mutedColor, self::DEFAULTS['muted']),
            'accent'      => $this->hex($this->accentColor, self::DEFAULTS['accent']),
            'buttonText'  => $this->hex($this->buttonTextColor, self::DEFAULTS['buttonText']),
            'font'        => $this->fontStack($this->font, self::DEFAULTS['font']),
            'headingFont' => $this->fontStack($this->headingFont, self::DEFAULTS['headingFont']),
            'headingCase' => $this->headingCase === 'uppercase' ? 'uppercase' : 'none',
            'card'        => $this->hex($this->cardColor, self::DEFAULTS['card']),
            'border'      => $this->hex($this->borderColor, self::DEFAULTS['border']),
            'radius'      => preg_match('/\A(?:0|(?:\d{1,2}(?:\.\d{1,2})?|\.\d{1,2})(?:px|rem|em))\z/', $this->buttonRadius) === 1 ? $this->buttonRadius : self::DEFAULTS['radius'],
            'shadow'      => $this->hex($this->buttonShadowColor, self::DEFAULTS['shadow']),
            'fontFaces'   => $this->fontFaces(),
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

    /**
     * @return list<array{family: string, weight: string, style: string, url: string}>
     */
    private function fontFaces(): array
    {
        $faces = [];

        foreach ($this->fonts as $font) {
            $family = is_string($font['family'] ?? null) ? trim($font['family']) : '';
            $weight = $font['weight'] ?? 'normal';
            $weight = is_string($weight) || is_int($weight) ? (string) $weight : '';
            $style  = $font['style'] ?? 'normal';
            $raw    = is_string($font['url'] ?? null) ? trim($font['url']) : '';
            $url    = str_starts_with($raw, '//') ? '' : ltrim($raw, '/');

            $valid = preg_match('/\A[\w][\w -]{0,59}\z/', $family) === 1
                && preg_match('/\A(?:normal|bold|[1-9]00)\z/', $weight) === 1
                && ($style === 'normal' || $style === 'italic')
                && preg_match('/\A(?!.*\.\.)[a-z0-9][a-z0-9\/_.-]*\.(?:woff2?|ttf|otf)\z/i', $url) === 1
                && strlen($url) <= 255;

            if ($valid) {
                $faces[] = ['family' => $family, 'weight' => $weight, 'style' => $style, 'url' => $url];
            }
        }

        return $faces;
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
