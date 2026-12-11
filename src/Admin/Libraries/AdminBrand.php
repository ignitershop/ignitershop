<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Libraries;

/**
 * Name, logo and colours of the admin, from setting('Admin.*') (config
 * IgniterShop\Admin\Config\Admin, overridable in .env or the settings table).
 * Without an own name or logo the sidebar shows the IgniterShop logo, and
 * the default colour is the one of the IgniterShop design manual.
 *
 * @internal
 */
final class AdminBrand
{
    /**
     * Electric blue, the action colour of the IgniterShop design.
     */
    public const string DEFAULT_COLOR = '#2e5bff';

    /**
     * Blue light: links in the dark theme, where the blue itself is too dark
     * for small text.
     */
    public const string DEFAULT_LINK_DARK = '#8ea8ff';

    /**
     * The IgniterShop logo files, under public/ (IgniterShopAssetsPublisher).
     */
    public const string LOGO_PATH = 'assets/brand/ignitershop/';

    /**
     * The admin's own name, else the shop's, else the seller's company.
     */
    public function name(): string
    {
        return $this->first(['Admin.name', 'Shop.name', 'Seller.companyName']) ?? lang('Admin.brand');
    }

    /**
     * URL of the admin's own logo (Admin.logo), or null.
     */
    public function logoUrl(): ?string
    {
        $logo = $this->first(['Admin.logo']);

        return $logo === null ? null : base_url(ltrim($logo, '/'));
    }

    /**
     * URL of the admin's logo for the dark theme (Admin.logoDark), or null:
     * then the main logo serves both themes. Only with an own logo.
     */
    public function logoDarkUrl(): ?string
    {
        $logo = $this->first(['Admin.logoDark']);

        return $logo === null || $this->logoUrl() === null ? null : base_url(ltrim($logo, '/'));
    }

    /**
     * Whether the sidebar shows the IgniterShop logo: the admin has neither
     * an own logo nor an own name.
     */
    public function isDefault(): bool
    {
        return $this->first(['Admin.logo', 'Admin.name']) === null;
    }

    /**
     * URL of an IgniterShop logo file: the lockup or the mark alone, for a
     * light or a dark background.
     *
     * @param 'lockup'|'mark' $layout
     * @param 'dark'|'light'  $ground
     */
    public function platformLogoUrl(string $layout, string $ground): string
    {
        return base_url(self::LOGO_PATH . 'ignitershop-' . $layout . '-' . $ground . '.svg');
    }

    /**
     * The first letter of the name, shown when the sidebar is folded.
     */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->name(), 0, 1));
    }

    /**
     * The primary colour as #rrggbb; an invalid value falls back to the default.
     */
    public function primaryColor(): string
    {
        $color = setting('Admin.primaryColor');

        if (! is_string($color) || preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($color), $match) !== 1) {
            return self::DEFAULT_COLOR;
        }

        $hex = strtolower($match[1]);

        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return '#' . $hex;
    }

    /**
     * The stylesheet that puts the primary colour into Tabler's variables.
     * Served from a URL (admin/theme.css), as the CSP allows no inline style.
     */
    public function css(): string
    {
        $color = $this->primaryColor();
        $rgb   = array_map(hexdec(...), str_split(substr($color, 1), 2));

        // White or dark text on the colour, whichever reads better (WCAG luminance)
        $channel   = static fn (float|int $value): float => ($value /= 255) <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
        $text      = $luminance > 0.179 ? 'var(--tblr-dark)' : 'var(--tblr-white)';

        // Links in the dark theme (admin.css): blue light for the default
        // blue, any other colour lightened the way Tabler does it
        $linkDark = $color === self::DEFAULT_COLOR ? self::DEFAULT_LINK_DARK : "color-mix(in oklab,var(--tblr-white) 40%,{$color})";

        return ":root,[data-bs-theme=light],[data-bs-theme=dark]{\n"
            . "--tblr-primary:{$color};\n"
            . '--tblr-primary-rgb:' . implode(',', $rgb) . ";\n"
            . "--tblr-primary-fg:{$text};\n"
            . "--admin-link-dark:{$linkDark};\n"
            . "}\n";
    }

    /**
     * Changes whenever the colour does, so the stylesheet URL can be cached.
     */
    public function version(): string
    {
        return substr(md5($this->primaryColor()), 0, 8);
    }

    /**
     * The first of the settings that is a non-empty string.
     *
     * @param list<string> $keys
     */
    private function first(array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = setting($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
