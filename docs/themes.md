# Themes

The storefront's look is a set of design tokens. The core's defaults are the IgniterShop default theme, which follows the [design manual](brand.md); an installation's theme overrides them. Views never name a colour, a font or a brand: they use the token utilities and the core components.

## Files

| File | Owner | Purpose |
|---|---|---|
| `resources/css/storefront.css` | IgniterShop | Default tokens (`@theme`), base styles, components |
| `resources/css/shop.css` | installation | Tailwind entry: sources, then the core, then the theme |
| `resources/css/theme.css` | installation | The shop's tokens, fonts and theme switches |
| `resources/dist/shop.css` | IgniterShop | The core built with the default theme, published while the installation has no build of its own |

Tailwind CSS v4 turns every token into a CSS custom property and its utilities read the property, so a later `@theme` block in the theme replaces the value everywhere. The result is one built `public/assets/css/shop.css`: `vendor/bin/tailwind --minify` from the shop's root (`composer css:build`), or `--watch` while working on the theme. See [Building a shop](building-a-shop.md#4-theme).

A shop without a build of its own gets the package's prebuilt CSS (`resources/dist/shop.css`, the default theme and IgniterShop's views only) when `php spark publish` runs; the first build of the shop replaces it, and publishing never overwrites a build. Platform maintainers rebuild that file with `composer css:fallback` in the package after changing `storefront.css` or a storefront view; a test fails when it is missing or empty.

## Tokens

The default values are those of the IgniterShop default theme.

| Token | Used for | Default |
|---|---|---|
| `--font-sans` | text face | Inter, then the system sans-serif |
| `--font-display` | large headings (`h1`, `h2`, `.font-display`) | `var(--font-sans)` |
| `--color-canvas`, `--color-surface`, `--color-surface-muted` | page, cards and panels, quiet backgrounds | `#F9FAFB`, `#FFFFFF`, `#F3F4F6` |
| `--color-ink`, `--color-ink-muted` | text, secondary text | `#111827`, `#4B5563` |
| `--color-line`, `--color-control` | decorative lines, form field borders (3:1) | `#E5E7EB`, `#6B7280` |
| `--color-sticker`, `--color-offset` | price tags and stamps, the flat shadow under buttons and cards | `#E5E7EB`, `#D1D5DB` |
| `--color-band`, `--color-band-raised`, `--color-band-line` | footer band | `#111827`, `#1F2937`, `#374151` |
| `--color-on-band`, `--color-on-band-muted`, `--color-on-band-accent` | text on the band, links and the focus ring on it | `#FFFFFF`, `#D1D5DB`, `#8EA8FF` |
| `--color-accent`, `--color-accent-strong`, `--color-on-accent` | primary actions, their hover, text on them | `#2E5BFF`, `#1F44D6`, `#FFFFFF` |
| `--color-accent-ink`, `--color-focus` | highlighted text and links, focus ring | `#2E5BFF`, `#2E5BFF` |
| `--color-success`, `--color-danger`, `--color-warning`, `--color-info` and their `-soft` fills | states | `#166534`/`#DCFCE7`, `#991B1B`/`#FEE2E2`, `#8A5A00`/`#FEF3DC`, `#1E40AF`/`#DBEAFE` |
| `--radius-card`, `--radius-control` | rounding of cards and fields | `0.75rem`, `0.5rem` |
| `--shadow-raised` | raised panels | a soft ink shadow |
| `--container-shop` | content width | `76rem` |

The default theme also maps Tailwind's `stone` scale, which older views still use, onto the neutral scale of the design (`--color-stone-50` … `--color-stone-950`).

Every text colour must reach WCAG AA (4.5:1) against the background it sits on, and control borders and the focus ring 3:1.

## Theme switches

A few things are not colours but still differ between shops. The core reads them from custom properties a theme sets on `:root`:

| Switch | Default | Example |
|---|---|---|
| `--shop-canvas-texture` | `none` | a `repeating-linear-gradient` grain over the page |
| `--shop-placeholder-texture` | `none` | a `background-image` over `.placeholder-image`, the panel shown where a photo is missing |
| `--shop-heading-case` | `none` | `uppercase` |
| `--shop-heading-tracking` | `-0.02em` | `0.02em` |
| `--shop-heading-weight` | `700` | `400` for a display face with one weight |
| `--shop-heading-leading` | `1.1` | `0.95` |
| `--shop-button-offset` | `0px` | `4px`: primary buttons sit on a flat shadow in `--color-offset` |

## A minimal theme

```css
@font-face {
    font-family: "Example Serif";
    font-display: swap;
    src: url("../vendor/fonts/example-serif/example-serif-latin-400-normal.woff2") format("woff2");
}

@theme {
    --font-sans: "Example Serif", ui-serif, Georgia, serif;
    --color-canvas: #faf7f2;
    --color-ink: #2b2420;
    --color-accent: #7a3e1d;
    --color-accent-strong: #5f2f15;
    --color-on-accent: #ffffff;
}

:root {
    --shop-heading-case: uppercase;
}
```

Tokens and switches the theme leaves out keep the default theme's values: Inter and the electric blue. A theme with its own look should set every colour token and every switch it relies on, so a new default in a later IgniterShop version does not change the shop. Older views still use Tailwind's `stone` scale and `white`; a theme can map those onto its palette (`--color-stone-50` … `--color-stone-950`, `--color-white`).

Inter is declared by the core with `@font-face`; a theme with other fonts never references it, so browsers never download it.

## The admin

The admin (Tabler) is the same for every shop and wears the IgniterShop theme: Inter, the ink scale and the electric blue, in a light and a dark mode. A shop sets its own logo, name and primary colour through Settings or `.env` (`Admin.logo`, `Admin.name`, `Admin.primaryColor`); without them the sidebar shows the IgniterShop logo. See [Admin UI](admin-ui.md#theme).
