# Brand

The IgniterShop design manual (version 1.0) defines the logo, colours and type of the project. The admin and the default storefront theme follow it. A shop puts its own brand on top through its theme and Settings ([Themes](themes.md), [Admin UI](admin-ui.md#theme)); this page is for contributors and for theme authors who start from the default.

## Colours

| Name | Hex | Use |
|---|---|---|
| Ink | `#111827` | text, the logo tile, dark grounds |
| Electric blue | `#2E5BFF` | the only action colour: primary buttons, links, checked controls, active tabs, focus rings |
| Blue light | `#8EA8FF` | blue text (links, code) on dark grounds |
| White | `#FFFFFF` | grounds, text on blue |

Neutrals: 50 `#F9FAFB`, 100 `#F3F4F6`, 200 `#E5E7EB`, 300 `#D1D5DB`, 400 `#9CA3AF`, 500 `#6B7280`, 600 `#4B5563`, 700 `#374151`, 800 `#1F2937`, 900 `#111827`.

Status colours are text on a fill:

| Status | Text | Fill |
|---|---|---|
| Success | `#166534` | `#DCFCE7` |
| Warning | `#8A5A00` | `#FEF3DC` |
| Danger | `#991B1B` | `#FEE2E2` |
| Info | `#1E40AF` | `#DBEAFE` |

Rules:

- Blue is for actions. One blue button per view.
- White on blue and blue on white are both 5.2:1, so the blue works for button labels, links and small text on white. Blue on ink is only 3.4:1, so it is for shapes and large type there. Small blue text on ink uses blue light (7.8:1).
- Amber `#F5A524` is the warning fill only, with ink on top. It is never text on white (2.0:1) and never a brand colour.
- Status is never colour alone: a badge always carries a word.
- No orange or red in brand elements, and never the CodeIgniter flame.

## Type

Inter (SIL Open Font License) for everything, the system monospace for code. `InterFontPublisher` publishes the variable font (latin and latin-ext) to `public/assets/vendor/fonts/inter`; nothing is loaded from a CDN.

| Style | Size / line | Weight | Use |
|---|---|---|---|
| Display | 48 / 52 | 700 | website hero |
| Title | 28 / 36 | 700 | page titles |
| Heading | 20 / 28 | 600 | sections, cards |
| Body | 15 / 24 | 400 | copy |
| Label | 14 / 20 | 600 | buttons, form labels |
| Small | 13 / 20 | 400 | tables, secondary text |
| Code | 13 / 20 | 400 | system monospace |

Headlines are bold with tight tracking (−0.02em). Numbers in tables use tabular figures and align right.

## Logo

The files are in the package's `public/assets/brand/ignitershop` (published to the installation's `public/assets/brand/ignitershop`):

| File | Use |
|---|---|
| `ignitershop-lockup-light.svg` | the default logo, on light grounds |
| `ignitershop-lockup-dark.svg` | the same on dark grounds (blue tile, white inside) |
| `ignitershop-mark-light.svg`, `-dark.svg` | the icon alone: tight spaces, the folded admin sidebar |
| `favicon.svg`, `favicon.ico`, `apple-touch-icon.png`, `icon-192.png`, `icon-512.png` | browser and home screen icons. The SVG switches between the ink and the blue tile with the browser's colour scheme. |

- Use the light file on light grounds and the dark file on dark grounds. Never put the ink tile on a dark ground, and never invert the logo with a filter.
- Keep half the icon height empty on every side. The lockup is at least 20 px high (the icon), the mark alone at least 16 px.
- The logo files are final artwork: do not redraw, recolour, outline, stretch or rotate them, and do not retype the wordmark.

## Admin and storefront

- The admin maps the brand onto Tabler, see [Admin UI](admin-ui.md#theme).
- The storefront's default tokens in `resources/css/storefront.css` are the colours and type above: ink text on white and neutral 50, the electric blue for primary buttons, links and the focus ring, an ink footer band with white text and blue light (`--color-on-band-accent`) for the focus ring and any blue text on it, Inter with bold, tight headings. See [Themes](themes.md) for the token values.
- The favicon is the installation's `public/favicon.svg`, else the IgniterShop icon.
