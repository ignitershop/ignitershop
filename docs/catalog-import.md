# Catalog import and export

## Export

`php spark catalog:export <directory> [--file catalog.json] [--all]` writes the catalog into a directory: a JSON file in the import format below and the original image files under `images/` (product images under `images/products/`, category images under `images/categories/`). Importing that directory into an empty shop gives the same catalog: categories with their tree, texts in every locale, slugs and meta texts, options and their values, products with their flags and the data of the product extensions, variants, prices, quantity prices, availability, stock and images with their type (photo, rendering, AI-edited) and alt text. A second export of the imported shop is identical to the first.

Only active products and visible categories are exported, unless `--all` is given. Documents are not exported yet.

The export also carries the rest of the shop, so one folder brings up a whole shop: its settings (name, logo, header menu, home and about page texts, seller details, the admin's look, the enabled languages) with the pictures under `public/` they use, and the content pages. See [Shop settings and pages](#shop-settings-and-pages) below. `--no-settings` leaves them out.

```
php spark catalog:export ~/shop-catalog --file shop.json
php spark catalog:import ~/shop-catalog/shop.json
```

A relative path (`catalog/shop.json`) is taken from the project root, wherever you start spark from; spark itself changes into `public/`, which the commands ignore. An absolute path is used as it is.

It is implemented by `IgniterShop\Catalog\Services\CatalogExporter`.

## Import

`php spark catalog:import <file.json> [--images <directory>] [--replace-images] [--no-settings]` brings categories and products in from a JSON file, for example a supplier's price list or another shop's export, and restores the shop's settings, content and pages when the file has them. Use `--no-settings` to bring in only the catalog, for example a supplier's file into a live shop. It is implemented by `IgniterShop\Catalog\Services\CatalogImporter`.

The import can run again. A category is matched by its name in the default locale under the same parent, an option and its values by code, and a product by the SKU of any of its variants (or the product's own SKU). Whatever matches is updated, not created twice.

### What a second import changes

- **Categories keep their texts.** A category that matches is not rewritten: its name, slug, description, meta texts and translations stay as they are in the shop, whatever the file says, and a locale the category does not have yet is not added from the file. Only the `position` (when the file gives one) and the image (when the category has none) are applied. The reason is that texts are edited by hand in the admin and their slugs are the category's URLs: a re-import of a supplier's file or another shop's export must not wipe the first or break the second. A category is matched by its name in the default locale under the same parent, so a renamed one in the file is a new category. To change a category's texts, edit them in the admin; the file cannot correct them.
- **Products are updated** from the file: texts, prices, variants and the rest of the table below.
- **Order of the products in a category.** The file's order is the "recommended" order of a category's listing (`product_categories.sort_order`): products new to a category go to its end, in the order of the file. A product that is already in the category keeps its place, so an order dragged in the admin stays and a re-import with another order in the file does not move anything. A product has no position of its own in the file (`products.position` is not read). The export orders products by `products.position`, not by this order, so importing an export into an empty shop does not reproduce the order of the products inside each category.
- **Order of the categories.** It follows `position` (see the table below): without it a new category goes to the end of its level in the order of the file.

```json
{
  "categories": [
    {"key": "business", "name": {"en": "For businesses", "de": "Für Unternehmen"}, "business": true},
    {"key": "pens", "parent": "business", "name": {"en": "Pens"}}
  ],
  "options": [
    {"code": "colour", "name": {"en": "Colour", "de": "Farbe"},
     "values": [{"code": "green", "name": {"en": "Green", "de": "Grün"}}]}
  ],
  "products": [
    {
      "sku": "PEN-1",
      "status": "active",
      "tax_class": "standard",
      "name": {"en": "Aluminium pen"},
      "short_description": {"en": "…"},
      "description": {"en": "…"},
      "price_net": "0.78",
      "stock": null,
      "weight_g": 12,
      "specs": {"en": [["Material", "aluminium"], ["Size", "ø10 × 137 mm"]]},
      "categories": ["pens"],
      "images": ["pen-1.jpg"],
      "documents": [{"file": "pen-1-manual.pdf", "title": {"en": "User manual"}, "public": true}],
      "variants": [
        {"sku": "PEN-1-GREEN", "gtin": "5996425916680", "options": {"colour": "green"}, "images": ["pen-1-green.jpg"]}
      ]
    }
  ]
}
```

The example assumes a shop whose default locale is `en` and which also runs in `de`; texts in a locale the shop does not support are skipped. Amounts take a dot or a comma before the cents (`0.78`, `0,78`).

| Field | Meaning |
|---|---|
| `key`, `parent` | link categories to each other and to products within the file |
| `position` | on a category: its place among the categories of the same parent (0 first). A new category without it goes to the end of its level, in the order of the file; a category that already exists is moved only when the file gives a `position`, so the order set in the admin stays. The export writes it |
| `business` | `true` makes a category a section for businesses: the storefront shows prices without VAT in it and below it |
| `name`, `description`, `short_description`, `care_instructions`, `safety_info` | per locale; only supported locales are taken |
| `specs` | product parameters per locale: a list of `[name, value]` pairs or `Name: value` lines. The product page shows them as a table and they go into the schema.org data |
| `options` | options (e.g. colour) with their values, created when missing; a variant picks values by code |
| `variants` | optional. Without them the product has one variant with the product's SKU. A variant takes the product's price, stock and weight unless it has its own `price` / `price_net`, `stock`, `weight_g`. The first one is the default |
| `gtin` | the EAN of a variant (or of a product without variants). One with a wrong check digit is left out with a note |
| `price` / `price_net` | the price with VAT, or without it. The net price is turned into the gross one with the tax class rate in force today. One of them is required. |
| `tax_class` | the code of a tax class; `standard` by default |
| `status` | `draft` by default, so imported products are checked before they go live |
| `stock` | a number tracks stock; `null` or a missing field does not |
| `images` | files relative to `--images` (by default the folder of the JSON file), on the product or on a variant (shown when that variant is chosen). They are added only to a product that has no images yet, unless `--replace-images` is given: then the new ones replace the old ones once they are in. They go through the same checks as an upload and must lie inside that folder. |
| `images` entries | a file name, or `{"file": "…", "kind": "photo", "alt": "…"}`: `kind` is `photo` (default), `render` (3D visualisation) or `ai` (a photo whose setting was edited with AI); the storefront badges the last two |
| `slug`, `badge`, `meta_title`, `meta_description` | per locale, like the name; a missing slug is made from the name |
| `made_to_measure` | the product's flag (`true`/`false`); left alone when missing |
| `extensions` | the data of the [product extensions](catalog-admin.md#product-extensions), an object per extension key, e.g. `{"gift_wrap": {"wrappable": true}}`; each extension takes its own and leaves what is missing alone, an unknown key is logged and skipped |
| `tiers` | a variant's quantity prices, `[{"min": 10, "price": "2.50"}]` (with VAT); replace the variant's tiers when given |
| `availability` | `in_stock` (default), `made_to_order` or `personalized` (needs personalisation before buying: never put into the cart directly, see [Page slots](slots.md)), with `lead_time_days` |
| category `active`, `image`, `slug`, `meta_title`, `meta_description` | `"active": false` hides a new category; `image` is a file in the import directory, set when the category has none |
| option value `swatch` | a colour swatch of the value, set when the value is created |
| `documents` | files in the same folder as the images, stored as the product's documents (see [media.md](media.md)): `{"file": "…", "title": {"en": "…"}, "public": true}` or just the file name. The title is taken in the shop's default language (or the first one given); without one the file name is shown. `public` is `true` unless set to `false` (internal documents stay in the admin). Each file is added once: a product that already has a document with that file name keeps it. They go through the same checks as an upload (type read from the content, size limit) and must lie inside that folder. |

A product imported earlier without variants keeps its single variant when it later comes with variants: that variant takes the SKU of the first one, so its price history and order lines stay. Variants not in the file are left alone.

On an update, a changed price is recorded in the price history (EU Omnibus), as when it is changed in the admin.

A key the importer does not read, on a category, a product or a variant, is not silently dropped: the command prints a line such as `PEN: unknown key "wrappable", skipped`. Check these lines when you import a file from an older or another shop's export; data of a product extension belongs under `extensions.<key>`, not at the top level of the product. A misspelled key and a valid one in the wrong place (`tiers` on a product instead of a variant) show up the same way.

The command prints what failed, with the product's position and SKU. It ends with a non-zero exit code when anything failed.

## Shop settings and pages

Besides `categories`, `options` and `products`, the export has a key per *section*: a class implementing `IgniterShop\Catalog\Contracts\CatalogSectionInterface`, registered in `IgniterShop\Catalog\Config\Catalog::$sections`. The importer runs every section whose key the file has, after the products; a key no section knows is ignored. The platform has two.

### `settings`

`IgniterShop\Catalog\Services\SettingsSection` carries the settings listed in `Catalog::$settings`, grouped by their class, and the pictures they point to:

```json
"settings": {
  "Shop": {"name": "Demo Shop", "logo": "media/brand/logo.svg", "menu": "[{\"label\":\"About\",\"url\":\"/about\",\"side\":\"left\",\"categories\":false}]"},
  "Home": {"heroTitle": "Welcome to Demo Shop", "heroImage1": "media/site/hero.jpg", "hidden": ["promo2"]},
  "About": {"people": "Anna | Founder | | media/team/anna.jpg"},
  "Seller": {"companyName": "Demo Ltd", "city": "Demo City"},
  "Languages": {"enabled": ["de"]},
  "translations": {"de": {"Home": {"heroTitle": "Willkommen bei Demo Shop"}}},
  "files": ["media/brand/logo.svg", "media/site/hero.jpg", "media/team/anna.jpg"]
}
```

- Only values the shop stored are exported, not the defaults from the config classes or `.env`. Values keep their type: `Languages.enabled` is a list, `Shop.menu` the JSON string it is stored as.
- `files` are the pictures under `public/` that a value names, on its own or as a cell of `a | b` lines (an about page photo, an Instagram post). The export copies them to `public/<path>` in the export directory; the import copies each one back into `public/` when it is missing there or different.
- On import a key not in the list is ignored, and each value is checked against the rules the list gives for it (the same rules as the admin form). An empty value removes the stored one, so the default applies again. Each group fires `settings.saved` (group, before, after), so the audit log records the change; a changed shop name refreshes the cached name of the error pages.
- `translations` holds the values stored for another language (settings context `lang:<locale>`, e.g. the German texts of the home page), by locale, then group. They go through the same allow-list and rules; lists are never translated, and a locale must look like one (`en`, `pt-BR`). A file without `translations` imports as before, and a translation left out keeps falling back to the default language's value.
- A picture is copied only when its path is a picture under `public/` (no `..`, no leading slash, an image extension), the file lies inside the import directory, the target stays inside `public/`, and the content is that kind of picture. An SVG is checked after XML parsing (no network, no DTD), so character references count as what they decode to: it is refused when it does not parse, has a DOCTYPE, an entity or a processing instruction, has scripts, `foreignObject` or XHTML elements, event handler attributes, animations that target a link or an event handler, or any `href`/`xlink:href` other than a same-document `#id` or a `data:image` raster (`IgniterShop\Catalog\Libraries\SafeSvg`).

**The list is opt-in.** Only what a domain lists leaves the shop: an export is a folder of plain files that gets copied around. Never list credentials, API keys or the mail settings. The section refuses the `Mail` group and any property that looks like a secret (`password`, `token`, `apiKey`, …) even when listed. A domain adds its settings from its `Config/Registrar.php`, as `Class.property` => CI4 validation rules; a key ending in `[]` holds a list and its rules apply to each item:

```php
public static function Catalog(): array
{
    return [
        'settings' => [
            'Shop.name'           => 'required|max_length[100]',
            'Languages.enabled[]' => 'alpha_dash|max_length[10]',
        ],
    ];
}
```

The platform lists `Shop.name`, `description`, `logo`, `shareImage`, `deliveryNote` and `menu`, every field of `Home` and `About`, every field of `Seller`, `Admin.logo`, `Admin.logoDark` and `Admin.primaryColor`, and `Languages.enabled`.

### `pages`

`IgniterShop\Pages\Services\PagesSection` carries the content pages with their texts in every locale:

```json
"pages": [
  {"code": "terms", "published": true, "footer": true, "position": 1,
   "title": {"en": "Terms and conditions", "de": "AGB"}, "slug": {"en": "terms"},
   "body": {"en": "…"}, "meta_title": {"en": "…"}, "meta_description": {"en": "…"}}
]
```

A page is matched by its code, a page without a code by its slug in the default locale. What matches is updated through `PageService`, so a changed published text records a new version (the one an order cites as the accepted terms); the rest is created. Pictures inside page bodies are not carried.

### Adding a section

Implement `CatalogSectionInterface` (`key()`, `export()` returning the data and the files to copy, `import()` returning log lines) and register the class from the domain's Registrar:

```php
public static function Catalog(): array
{
    return ['sections' => [MySection::class]];
}
```

Read files only from inside the import directory (`CatalogImporter::fileInside()`), and validate everything: the file may come from anywhere.
