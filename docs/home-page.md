# Home page

The storefront home page (`/`, `IgniterShop\Shop\Controllers\HomeController`) is built from
products and categories plus content the admin sets in **Content › Home page**
(`admin/home-page`, `admin.settings`). Nothing on it is hardcoded for one shop.

## Sections

| Section | Settings | Without settings |
|---|---|---|
| Hero | stamp (`heroEyebrow`), title + accent words, text, two buttons (label + link) | title = shop name, text = shop description, "Shop now" to the first top category, the second button from `Home::$heroSecondaryDefault` when a package sets it |
| Slideshow | beside the hero text: the newest own products with a photo (`Home::$heroSlides`, 5), fading every `Home::$heroSlideSeconds` (5; 0 = only arrows, dots and swipe), paused on hover, focus, hidden tab and for reduced motion; the round sticker sits on it | the two photos under `public/` with alt text, else neutral placeholders (a theme may lay a texture over them) |
| Fact | a figure and a sentence under the buttons (`statValue`, `statText`) | hidden |
| Running band | one item per row | the top categories, linked |
| New products | section title | "New in"; a sideways row (`.rail`, `rail` in shop-ui.js) of the 12 newest products, four whole cards on large screens with the fifth peeking in; products only in sections for businesses are left out |
| Promo tiles | two tiles: small heading, title, text, button | hidden (a tile needs a title) |
| Instagram | profile URL, posts | hidden without a profile URL |

Links are either absolute `https://` URLs or paths on the site (`/b2b`); anything else is
refused. Picture paths must stay under `public/` (no `..`).

The band animates with CSS and stands still for visitors who prefer reduced motion; its
second copy is `aria-hidden`.

## Pictures

Every picture field of the content forms (the home page photos, the about page photo, the
shop logo, the share image, the admin logo and the admin logo for the dark mode in **Settings › Shop**) has an upload button with a preview, a
"Choose uploaded" list of the pictures uploaded before (`admin/site-images`, loaded with htmx)
and, under a collapsed **Advanced**, the path that is actually stored. The setting still holds
a path under `public/`, so the storefront and `catalog:export`/`catalog:import` see an ordinary
picture.

`IgniterShop\Shop\Services\SiteImages` stores an upload:

- the type is read from the content (finfo, then `getimagesize`) and must be JPEG, PNG or WebP;
  SVG is refused (it can carry scripts) but a vetted SVG can still be entered as a path;
- size and dimensions are limited;
- GD decodes the picture and writes it again under a random name (`<32 hex>.<ext>`), which
  drops EXIF/GPS and anything hidden in the file.

`IgniterShop\Shop\Config\SiteImages` (`.env` prefix `siteImages.`):

| Setting | Meaning | Default |
|---|---|---|
| `path` | folder under `public/` the pictures go to | `media/site/` |
| `maxBytes` | largest upload | 8 MB |
| `maxSide`, `maxPixels` | largest picture | 8000 px, 40 MP |
| `quality` | JPEG/WebP quality of the written picture | 88 |
| `libraryLimit` | pictures in the "Choose uploaded" list | 60 |

Without JavaScript the file input and the path input still work as plain inputs; the
behaviour is `imageField` in `public/assets/js/image-field.js`. Another admin form can reuse
the field: include `IgniterShop\Shop\Views\Admin\_image_field` in a multipart form and take the
upload with `IgniterShop\Shop\Libraries\ImageUploads::take('uploads.<field>')`.

## Showing and hiding sections

Every card of the home and about page forms has a **Show on the site** switch. The hidden
sections are stored as a list of section keys in `Home.hidden` and `About.hidden` (default:
none, everything is shown) and carried by `catalog:export`. A hidden section keeps its texts,
so switching it on again brings it back as it was.

| Page | Section | Hiding it leaves out |
|---|---|---|
| Home | `hero` | the title, text, buttons and slideshow (a visually hidden `h1` with the title stays) |
| Home | `photos` | the fallback photos, the sticker and the fact |
| Home | `band` | the running band |
| Home | `featured` | the row of new products |
| Home | `promo1`, `promo2` | that tile |
| Home | `instagram` | the Instagram tiles |
| About | `story` | the steps, the signature and the Instagram tiles |
| About | `facts` | the figures and the people |
| About | `cta` | the closing band |

The about page introduction cannot be hidden (`AboutSettings::ALWAYS_SHOWN`): it holds the
title, and a page without a title is a 404. Each switch posts `visible[<section>]` (0 from a
hidden input, 1 when checked), so a request without the switches leaves them as they are.

## Languages

When **Settings › Languages** switches on more than the default language, the home and about
page forms get a tab per language. The default language's tab is the full form; another
language's tab (`?lang=en`) has only the texts: text and textarea fields and the rows made of
text only (running band, steps, figures). Pictures, links, the Instagram posts, the people and
the section switches are shared and set on the default tab.

A translation is stored in the codeigniter4/settings context `lang:<locale>`
(`ContentSettings::CONTEXT_PREFIX`); an empty field removes it. The storefront reads every text
with `ContentSettings::value($field, $locale)`, so `/en/` shows the English text and falls back
to the default language's text (or its config default) where the translation is empty. The
translation form shows the default text as the placeholder. `catalog:export` carries the
translations under `settings.translations` (see [catalog import](catalog-import.md)).

A posted translation of a language that has been switched off since is refused, so it never
overwrites the default language's texts.

## Rows

The list fields (running band, Instagram posts, the about page steps, figures and people) are
edited as rows with one input per column, with buttons to add, remove and move a row
(`contentRows`, `public/assets/js/content-rows.js`). The server renders the stored rows plus one
empty row, so without JavaScript they are plain inputs and one row can be added per save.

They are still stored as one line per row with the cells joined by ` | ` (`a | b`), so the
storefront, `ContentSettings::splitLines()`, the export and older data keep working. The columns
of each field are `ContentSettings::COLUMNS` (field => column => type: `text`, `image`, `url`,
`https`); `joinRows()` and `splitRows()` convert between rows and lines. A cell may not contain
`|` (the form refuses it), a row needs its first cell, picture cells must be paths under
`public/` (or an upload) and link cells must be valid links.

## Config

`IgniterShop\Shop\Config\Home` holds the defaults (all empty), overridable in `.env`
(`home.heroTitle = …`). Values saved in the admin are stored by codeigniter4/settings under
`Home` and audited (`settings.saved`).

- `instagramCount` (6): tiles in the Instagram section.
- `instagramFeed`: the class that supplies posts.

## Extension point: Instagram feed

`IgniterShop\Shop\Contracts\InstagramFeedInterface::posts(int $limit)` returns
`InstagramPost` objects (picture URL, post URL, alt). The default `ManualInstagramFeed` reads
the "Posts" field, one `image path | https post URL` per line. An installation can register a
class that reads the Instagram API (cache the result; never throw, return `[]` on failure —
the section then shows placeholder tiles linking to the profile):

```php
// app/Config/Registrar.php or a domain Registrar
public static function Home(): array
{
    return ['instagramFeed' => \App\Libraries\InstagramGraphFeed::class];
}
```

# About page

`/about` (`AboutController`) is set in **Content › About us** (`admin/about-page`) and stored
under `About` (`IgniterShop\Shop\Config\About`). It is a 404 until it has a title; once it does,
the footer links it. Sections: a stamp and a headline with accent words, paragraphs (separated
by an empty line, plain text) beside a photo or a placeholder, the steps (title and text), a row
of figures (value and label), people (name, role, phone, photo) and a dark band with a button. Both content pages share `ContentSettings` (fields, validation, audit) and the admin
form `Views/Admin/content_settings`.

# Header menu

**Content › Menu** (`admin/menu`) lists the header links: label, link (https or a path on the
site), side (left of the logo or right of it, before the account) and an optional submenu with
the top categories. It is stored as JSON in `Shop.menu` (`MenuSettings`). Without entries the
header lists the top categories with their subcategories, as before. On small screens every
entry is in the menu behind the button.

On a category or product page the entry whose categories contain the page is marked as the
section (`MenuItem::$active`, `aria-current="true"`); the page itself is `current`
(`aria-current="page"`).

The header sticks to the top; once the page scrolls it gets compact and casts a shadow
(`siteHeader`, `data-scrolled`). `scroll-padding-top` keeps in-page targets below it.

# Product facts and shipping note

Under the product a row shows its parameters, care instructions and the shipping and returns
text from **Settings › Shop** (`Shop.deliveryNote`); made-to-measure products add that they
cannot be returned. Columns without content are left out.
