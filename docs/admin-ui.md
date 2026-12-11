# Admin UI

How the admin is put together, and what a domain uses to add screens that feel the same as the rest. The admin is Tabler (Bootstrap 5) with htmx and the Alpine CSP build. There is no build step and no inline script or style (strict CSP).

## Layout

The layout is the Admin domain's, `IgniterShop\Admin\Views\Layouts\admin` (the installation's `Config\Layouts::$admin`), with its partials next to it.


- **Sidebar:** sections and entries come from the domains, through `AdminMenu()` in each domain's `Config/Registrar.php` (see `IgniterShop\Admin\Config\AdminMenu`). Sales holds orders and customers, Content the pages and what the storefront shows (home page, about us, menu), Settings the configuration. Every settings page has the section name as its `page-pretitle`, and an entry and the title of the page it opens use the same words.
- **Top bar:** sticky, above every page (`src/Admin/Views/Layouts/_topbar.php`). It holds the sidebar fold toggle, the command palette (see below), a link to the shop and the light/dark switch. The folded sidebar and the colour mode are remembered in localStorage.
- **Brand:** name, logo and primary colour come from `setting('Admin.*')` (`IgniterShop\Admin\Config\Admin`). The colour is served as `admin/theme.css`. See [Theme](#theme) below.
- **Dashboard notices:** a domain puts a notice at the top of the dashboard through `IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface`, registered in `Dashboard::$noticeProviders` from its Registrar. The Languages domain uses it to report missing translations.
- **Dashboard figures:** the sales KPIs, revenue chart, top products, latest orders and low stock come from the `IgniterShop\Admin\Contracts\DashboardStatsProviderInterface` set in `Dashboard::$statsProvider`; the Admin domain only draws them and caches the sales figures for `Dashboard::$cacheTtl` seconds. The Orders domain registers its `DashboardStats`; what it counts (bank transfer methods, chart days, list lengths) is `IgniterShop\Orders\Config\SalesStats` (`.env` prefix `salesstats.`). Without a provider the dashboard shows its notices and a welcome card.
- **Flash messages:** shown as toasts in the bottom corner. A success hides itself and an error stays until it is closed. Validation errors (`errors`) become toasts too, unless the page shows them itself: a view that renders an error summary or marks invalid fields ends with `$this->setVar('showsErrors', $errors !== [])` (or whatever condition matches what it showed), so nothing appears twice. Set it last, after the sections: a nested `view()` with `saveData` off drops data set before it.

## Theme

The admin wears the IgniterShop theme from the [design manual](brand.md): Tabler 1.7.5 with `data-bs-theme-base="gray"` on `<html>` and `tabler-themes.min.css`, so Tabler's neutrals are the brand's ink scale, then the theme rules at the top of `public/assets/css/admin.css`:

- **Inter** for all text (`--tblr-font-sans-serif`), self-hosted by `InterFontPublisher`.
- **Electric blue `#2E5BFF`** as the primary colour: buttons, links, checked controls, active tabs, focus rings. White text on it.
- **Amber `#F5A524`** for warnings only, with ink text on the fill and the darker `#8A5A00` wherever Tabler prints yellow as text on a light ground.
- **Dark theme:** the light/dark switch in the top bar sets `data-bs-theme` on `<html>`. Links turn blue light (`#8EA8FF`), because small blue text on ink is too dark. The sidebar follows the colour mode: white in the light theme, ink in the dark one.
- Page titles and `h1`/`h2` have tight tracking (−0.02em), and tables use tabular figures.

**Logo.** Without an own name or logo the sidebar shows the IgniterShop lockup: `ignitershop-lockup-light.svg` in the light theme, `-dark.svg` in the dark one, swapped by Tabler's `hide-theme-dark` / `hide-theme-light` classes (no script, no automatic inversion). The folded sidebar shows the mark alone. The files are in the package's `public/assets/brand/ignitershop` and published to `public/assets/brand/ignitershop`.

**Overrides.** An installation keeps its own look through Settings or `.env`:

| Setting | `.env` | Effect |
|---|---|---|
| `Admin.logo` | `admin.logo` | a picture under `public/` in the sidebar instead of the IgniterShop logo (Settings › Shop › Admin logo). It must read on the light and the dark sidebar, or be paired with `Admin.logoDark`. |
| `Admin.logoDark` | `admin.logoDark` | optional second logo for the dark theme (Settings › Shop › Admin logo, dark mode). The sidebar swaps the two with Tabler's `hide-theme-dark` / `hide-theme-light` classes; empty: `Admin.logo` is shown in both themes. It has no effect without `Admin.logo`. |
| `Admin.name` | `admin.name` | the name as text in the sidebar, when there is no logo |
| `Admin.primaryColor` | `admin.primaryColor` | another primary colour (`#rrggbb`). The text colour on it is picked for contrast, and the dark theme's links are a lightened version of it. |

The browser title uses `Admin.name`, else the shop's name, else the seller's company name. The favicon is the installation's `public/favicon.svg`, else the IgniterShop icon.

## Command palette and global search

The search field in the top bar opens a palette (`IgniterShop\Admin\Views\Admin\search\_palette`, `public/assets/js/command-palette.js`). **Ctrl+K** (**⌘K** on a Mac) opens and closes it anywhere, **/** opens it when the focus is not in a field.

- **Quick actions:** with nothing typed it lists the sidebar entries the user may open, then the actions domains register (New product, New category, …). Typing filters them in the browser, ignoring case and accents.
- **Records:** from 2 characters on, htmx asks `admin/search?q=` (200 ms after the last key) and shows the results above the quick actions, grouped with icons, plus a link to all results. Without htmx, for example with JavaScript off or from a bookmark, the same URL is a full results page with more results per group.
- **Keyboard:** ↑/↓ move the active option and the pointer follows it, Enter opens it as a normal boosted navigation, Esc closes the palette and gives the focus back to the trigger. The input is a `combobox` over one `listbox` with `aria-activedescendant`.
- **Permissions:** `admin/search` is under `admin*` (`admin.access`), and each provider runs only for users holding its permission. A provider that throws is logged and left out, so the others still answer.

**Adding a provider.** Implement `IgniterShop\Admin\Contracts\AdminSearchProviderInterface` in the domain:

- `permission()`: the permission the user needs, e.g. `orders.manage`.
- `search(string $query, int $limit)`: at most `$limit` `IgniterShop\Admin\Data\AdminSearchResult` (group, title, url, subtitle, icon), with already translated texts and the exact matches (number, SKU) first. Use the Query Builder with bindings. Its `like()` does not escape `%` and `_`, so pass values through `IgniterShop\Admin\Libraries\SearchTerm::like()`.

Then register it, and any quick action, from the domain's Registrar. Both are lists, so they are appended:

```php
public static function AdminSearch(): array
{
    return [
        'providers' => [OrderSearchProvider::class],
        'actions'   => [
            ['label' => 'Catalog.admin.products.new', 'route' => 'admin-catalog-product-new', 'icon' => 'plus', 'permission' => 'catalog.manage'],
        ],
    ];
}
```

An action is shown when the user has its permission and its route exists. Its optional `query` (`['quick' => 'toShip']`) is added to the URL, so an action can open a filtered list: Orders registers its quick filters this way (orders to ship, unpaid bank transfers). `IgniterShop\Admin\Config\AdminSearch` also holds `minLength` (2), `maxLength` (100), `perGroup` (5 in the palette) and `perGroupPage` (20 on the results page). Groups appear in the order the providers are registered.

## Interaction rules

- **Links and forms:** plain `<a href>` and `<form method="post">`. `hx-boost` on `<body>` turns them into htmx requests, and they still work without JavaScript.
- **Changes made in place:** a switch in a list, a drag and drop or an inline edit posts with `hx-post` and `hx-swap="none"`, unless the screen needs a fresh partial. The controller answers in one of two ways:
  - With htmx: `view('IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback', ['type' => 'success'|'danger', 'message' => …])`. This adds a toast out of band and refreshes every CSRF field on the page. The refresh is needed because each verified POST regenerates the token (`Security::$regenerate`). Without it, the next form on the page would fail.
  - Without htmx: a redirect with a flash message.
- **Confirmations:** `hx-confirm="…"` (also on boosted forms) and `window.adminConfirm(message, {tone, label})` (a promise) open the admin's own dialog (`src/Admin/Views/Layouts/_confirm.php`) instead of the browser's box. It looks like a danger dialog ("Yes, continue" on a red button), right for deleting or for anything that reaches a customer. The element with `hx-confirm` may set `data-confirm-tone="primary"` for an action that destroys nothing (a role change, a bulk price change) and `data-confirm-label` for the button, best the action itself ("Change role").
- **Request feedback:** `public/assets/js/admin-feedback.js` disables the submit button that sent an htmx request (`aria-busy`) until the answer arrives, so a slow action cannot be sent twice, and runs a thin progress bar along the top while any request takes longer than 150 ms (`admin-feedback.css`, static under `prefers-reduced-motion`). A request that fails (an error status or no connection) adds the error toast `App.admin.requestFailed`; a boosted navigation to an error page loads that page instead (`htmx-boost.js`). An answer that carries its own message for the page sends `X-Swap-Error: true` and is swapped like a normal one.
- **Out of sync:** when the browser's state can no longer be trusted (for example a refused move), set the flash error and answer `HX-Refresh: true`.
- **Lists:** numbers and money are right-aligned (`text-end` on the header and the cells) and tables use tabular figures. An empty list renders `IgniterShop\Core\Views\Layouts\Admin\_empty` (icon, title, and `filtered` with `clearUrl`, or `action`): with active filters it offers to clear them, otherwise the button that creates the first record where the list can create one. A header checkbox that checks every row is the `selectAll` component (`x-on:change="toggleAll($event)"`). Dates show in the language's pattern, `toLocalizedString(lang('App.formats.dateTime'))`.
- **Components:** behaviour lives in `Alpine.data()` components in `public/assets/js`, never in the markup. The CSP build evaluates property access, method calls with arguments, and simple object literals. It does not evaluate arbitrary JavaScript.
- **Registering scripts:** add a file and its Alpine plugins to `IgniterShop\Core\Bundles\AdminScriptsBundle`. Every admin page loads them before Alpine. A boosted navigation does not run scripts, so a page cannot bring its own.
- **Basics first:** a form shows what a shop owner normally fills in. Fields with a good default, such as the URL slug, SEO texts, legal extras, the VAT class or the SKU, go into a collapsed `<details class="form-advanced">` ("Advanced"). It opens by itself when one of its fields has an error. The translations partial takes them as `advanced`, and the SEO block is its own collapsed part. A new product needs only a name and a price: the SKU, if left empty, is made from the name (`ProductService::skuFor()`). A new variant needs only a price: its SKU is made from the product's SKU and the chosen option values (`TSHIRT-1-M`); SKU, GTIN, weight, order, availability and quantity prices are in its advanced part.
- **Action bar:** every form ends with one `<div class="form-actions">`: the Save button first (`btn btn-primary`), then Cancel as a link (`btn btn-link`) back to where the admin came from. It sticks to the bottom of the window while a long form scrolls under it and sits after the last field on a short one (`public/assets/css/admin-forms.css`). A second way to save, such as "Save and publish", is another submit button in the bar with its own `formaction`, never a separate form next to it. Delete and other actions that do not save the form stay in the page header.
- **Field hints and errors:** give a control's hint the id `{id}-hint` and its error `{id}-error`, and put `field_aria($id, $hasHint, $hasError)` on the control. It adds `aria-describedby` naming the ones shown and `aria-invalid="true"` with an error, so a screen reader reads both with the field. A form label is always a real `<label class="form-label">`, never a placeholder; an empty table header (actions) gets a `visually-hidden` text.
- **Long pages:** a long page splits into tabs with the `pageTabs` component (`public/assets/js/page-tabs.js`): the sections are `<section id="…" data-tab-panel aria-labelledby="tab-…">`, the tab links have `id="tab-…"`, the nav calls `show('…')` and handles the keys (`x-on:keydown="navigate"`: ←/→, Home, End; only the active tab is in the tab order, `x-bind:tabindex="tabIndex('…')"`). The open tab is kept in the URL fragment. After a redirect, which drops the fragment over htmx, the controller passes the tab back as `data-active` from a `tab` flash value (`->with('tab', 'images')`). The product edit page uses it (details, images, variants, price history).
- **Libraries:** solve things with Alpine (including its official plugins), htmx and native HTML first. Add a library only when there is no reasonable way without it. Libraries are Composer `package` repositories pointing at npm tarballs with a checksum, published by `app/Publishers`.

## Drag and drop

Use Alpine's sort plugin (`@alpinejs/sort`, which is SortableJS inside), loaded for every admin page:

```html
<ul x-sort="move($item, $position, 12)" x-sort:group="categories" x-sort:config="sortOptions">
    <li x-sort:item="34"><span x-sort:handle>…</span> …</li>
</ul>
```

- **Moving between lists:** lists that share an `x-sort:group` exchange items. Only the list an item lands in calls its handler, so the handler's arguments can say where that list is (here, its parent id).
- **`x-sort:config`:** reads a property of the component, for example SortableJS options.
- **During a drag:** `body.sorting` is set, so CSS can highlight the drop zones. Do not change their size while dragging, or the rows jump away from the pointer.

## Category tree

`admin/catalog/categories` (`IgniterShop\Catalog`, `public/assets/js/category-tree.js`) works like this:

- **Drag and drop:** drag a category by its handle to reorder it within its level. Drop it into the indented space under another category to make it a subcategory. Every branch, even an empty one, has that space.
- **Saving a move:** each drop posts `category_id`, `parent_id` (empty for the top level) and `position` to `admin/catalog/categories/place`. `CategoryService::place()` refuses a cycle, then numbers the children of the target parent 0, 1, 2, …
- **Visibility switch:** each row has a switch that shows or hides the category in the shop (`admin/catalog/categories/{id}/active`).
- **Folding:** branches fold and unfold, and there are buttons to expand or collapse everything. The folded branches are remembered in the browser.
- **Search:** shows the matching categories with their parents. Dragging is off while the search filters the tree.
- **Image:** a category may have one image (`IgniterShop\Catalog\Config\CategoryImages`, the same limits as product images, 320/640/1200 px renditions). It is checked and written by `IgniterShop\Catalog\Libraries\ImageProcessor`, the same as product photos. The storefront uses it for the category tiles on the home page and for subcategories, and as the og:image of the category page. A new upload replaces the old files, and deleting the category removes them.
- **Placement in the form:** the category form places a category the same way. It shows a small tree of the other categories, with the edited category, or "this category" for a new one, as the only row that can be dragged.
  - Its own subcategories move with it, so they are not shown.
  - Where it lands goes into `parent_id` and `position` and is saved with the form (`CategoryService::place()`).
  - Without JavaScript, a parent select is shown instead, and a category that changes parent goes to the end of its new level.

## Language tabs

The catalog forms show translated fields in tabs (`IgniterShop\Catalog\Views\Admin\partials\translations`, `public/assets/js/translation-tabs.js`):

- **Default locale:** always present.
- **Other locales:** appear when they have a translation or when the admin picks them from **Add language**. Until then their fieldset is disabled, so the browser submits nothing for them.
- **Removing a translation:** this enables a hidden `translations_removed[]` field for that locale. `AdminController::removedLocales()` turns it into the locales to delete. Removal never applies to the default locale or to a locale that is still submitted. The controller then calls the service's `deleteTranslation()`, which goes through `TranslationWriter::delete()`.
- **Without JavaScript:** every locale is shown and submitted.

Partial parameters:

| Parameter | Meaning |
|---|---|
| `fields` | field => `text` or `textarea` |
| `seo` | `['kind' => 'category' or 'product']`: puts `meta_title` and `meta_description` into a search engine block with a live preview |
| `placeholders` | field => example text, over `Catalog.placeholders.<field>` |

**Other domains** render their own fields and put them in the same tabs with `IgniterShop\Core\Views\Admin\translation_tabs` (shipping and payment methods, pages, discounts):

| Parameter | Meaning |
|---|---|
| `locales` | the enabled locales, default first |
| `labels` | locale => tab label |
| `panes` | locale => the fields of that locale, rendered and escaped |
| `filled` | locales that already have a translation (their tab is shown) |
| `invalid` | locales with a validation error (their tab is shown, the first one opens) |
| `removable` | `false` hides "Remove translation", for a form whose controller never deletes a locale it does not receive (default `true`) |

A locale that is not added is disabled, so the controller must treat a locale it does not receive as one without a translation. Fields of a locale that have a good default (a page's URL slug and search engine texts) go into a collapsed advanced part inside its pane.

## Pages and discounts

- **Pages:** a draft's action bar has **Save and publish** next to Save, a submit button with `formaction` pointing at `admin/pages/save-publish` (new) or `admin/pages/{id}/save-publish`. The form is saved first; only when it is valid is the page published. A published page has no such button: saving publishes changed text as a new version, and Unpublish stays in the header. The code and the order are in the advanced part.
- **Discounts:** the `discountForm` component (`public/assets/js/discount-form.js`) shows the percentage or the amount for the chosen type, and the category or product list for the chosen scope; the hidden fields are still submitted and ignored by the server. Categories and products are chosen with the catalog's searchable checkbox list (`categoryPicker`), the conditions (minimum order, dates, limits) are a collapsed part. Without JavaScript every field is shown.

## Codes made from the name

A code that other records refer to (shipping and payment methods, product and variant SKUs) is never required up front. Left empty on a new record, it is made from the name in the default locale: shipping and payment methods get `osobny_odber`, `osobny_odber_2`, … (`ShippingMethodAdmin::codeFor()`, `PaymentMethodAdmin::codeFor()`). The field sits in the advanced part and, once saved, is shown read-only and never changes, because carts, orders and payment rules refer to it.

## Search engine texts

`IgniterShop\Catalog\Contracts\MetaSuggesterInterface` suggests a page title and meta description from the name and text of a category or product.

- **Where it is used:** the storefront uses the suggestion whenever the admin leaves the fields empty. The admin form shows the same suggestion as placeholders and in a search result preview (`admin/catalog/seo-preview`, loaded by htmx as the admin types), with character counts and a button to take a suggestion over.
- **Default implementation (`DefaultMetaSuggester`):**
  - Title: `Name | Site` when it fits the title length, otherwise the name alone.
  - Description: the page text as plain text cut at a word. Without text, a sentence from `Catalog.seo.*Description`.
- **Config (`IgniterShop\Catalog\Config\Seo`, `.env` prefix `seo.`):**

  | Setting | Meaning | Default |
  |---|---|---|
  | `suggester` | the implementation class | `DefaultMetaSuggester` |
  | `titleLength` | title length limit | 60 |
  | `descriptionLength` | description length limit | 160 |
  | `siteName` | name used in titles; empty uses the `Shop.name` setting | empty |

- **og:title:** the page's own name. `og:site_name` already names the shop.

## Products and categories

- **Product list filter:** the product list filters by category (`?category=<id>`), with everything below it. The product count in the category tree links there.
- **Bulk actions:** check products in the list and put them into a category or take them out of it (`ProductService::addToCategory()` and `removeFromCategory()`). The bulk form posts with the list filters and answers with the refreshed list and a toast. A product's main category stays first: an added category goes after its current ones. Quick edit, bulk status and price, duplicating and the CSV export and import are described in [catalog-admin.md](catalog-admin.md).
- **Product form:** a product's categories are chosen in a tree with search and a "chosen only" switch. The main category is marked next to the checked ones (`product_categories.position` 0).
- **Recommended order:** each category has a "recommended" order of the products placed in it (`product_categories.sort_order`), set by dragging on the category's "Order the products" page (`admin/catalog/categories/{id}/products`, `ProductService::orderInCategory()`). A product added to a category goes to the end of its order, and changing a product's categories keeps its place in those it stays in.
- **Storefront default:** "Recommended" (`ProductSort::Recommended`) is the default sort of a category page. The category's own products come first in that order, then products of its subcategories, newest first.
- **Product images** (`public/assets/js/product-images.js`):
  - **Adding:** photos are dropped on the upload area, picked, pasted with Ctrl+V or taken with a phone camera. Each shows a preview at once (CSP `img-src blob:`). A photo longer than 2560 px, heavy, or in another format (HEIC on Safari) is redrawn smaller in the browser before upload, turned upright by its EXIF data.
  - **Sending:** files go one after another with a progress bar, as `XMLHttpRequest` posts that the server answers with the image's card (201) or the reason (422). The regenerated CSRF token comes back in `X-CSRF-TOKEN`. The server still checks and re-encodes every file (`ImageProcessor`).
  - **Arranging:** the grid is sorted by dragging, and the first image is the main one ("make main" moves it first). Alt text and variant save as they change, and delete works in place, all with htmx and a toast.
