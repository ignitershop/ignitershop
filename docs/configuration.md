# Configuration reference

Every setting of the platform is a public property of a CodeIgniter config class (`BaseConfig`) in `src/<Domain>/Config/`. This page lists all of them, domain by domain, with their defaults. The domain pages explain the settings in context; this is the place to look one up. Config classes, their properties and `.env` keys are part of the [public API](public-api.md).

## How a value is set

A property starts with the default written in the class. Three things can change it, applied in this order:

1. **Registrars.** Every `Config/Registrar.php` CodeIgniter discovers (a domain's, a country pack's, the installation's `app/Config/Registrar.php`) may have a static method named after the short class name that returns the keys to change:

    ```php
    public static function SalesStats(): array
    {
        return ['chartDays' => 14];
    }
    ```

    Values are merged with `array_merge()`: a scalar or a string key replaces the value, a list is appended to. Check the result with `php spark config:check SalesStats`.

    **A scalar the platform sets cannot be changed from the installation's Registrar, except the few keys marked "shop wins" below.** CodeIgniter applies the discovered Registrars in turn, each one merged over the result of the previous ones. The installation's `app/Config/Registrar.php` runs first, because the `Config\Autoload` PSR-4 entries (the `App` and `Config` namespaces) are registered before Composer's namespaces and the namespaces are searched in that order; the platform's `IgniterShop\Core\Config\Registrar` runs after it. Where the platform returns a scalar it is the last to assign it, so its value wins and the installation's is dropped without a message. Where it returns a list or a map, the two are merged by `array_merge()`: list items are appended, a string key is replaced as a whole. Keys the platform does not return are the installation's to set. The platform's Registrar sets:

    | Class | Key | Kind | The installation's Registrar |
    |---|---|---|---|
    | `App` | `indexPage`, `forceGlobalSecureRequests`, `CSPEnabled` | scalar | platform wins |
    | `App` | `allowedHostnames`, `proxyIPs` | list, map | merged (also `app.allowedHostnames`, `app.proxyIPs` in `.env`, comma-separated: the platform reads them itself) |
    | `Filters` | `aliases` | map | merged by key |
    | `Filters` | `globals.before`, `globals.after` | list under a string key | the platform's list replaces the shop's whole list |
    | `Filters` | `filters` | map | merged by key, but `auth-throttle`, `session`, `permission:admin.access` and `password-reset` are replaced as a whole |
    | `ContentSecurityPolicy` | `defaultSrc`, `styleSrc`, `fontSrc`, `frameAncestors`, `baseURI`, `objectSrc`, `upgradeInsecureRequests` | scalar | platform wins |
    | `ContentSecurityPolicy` | `scriptSrc`, `imageSrc`, `connectSrc`, `frameSrc`, `formAction` | list | merged: the shop's sources are kept and appended to |
    | `ContentSecurityPolicy` | `scriptSrcElem`, `scriptSrcAttr`, `styleSrcElem`, `styleSrcAttr`, `childSrc` | empty list | merged |
    | `Exceptions` | `errorViewPath` | scalar | shop wins |
    | `Honeypot` | `container` | scalar | platform wins |
    | `Session` | `driver` | scalar | platform wins |
    | `Session` | `savePath` | scalar | shop wins |
    | `Email` | `mailType`, and in development the SMTP settings and the sender | scalar | shop wins |
    | `Cookie` | `secure` | scalar | platform wins |
    | `Security` | `csrfProtection` | scalar | platform wins |

    **Shop wins.** For the keys marked so, the platform leaves its value out when the installation's Registrar (the one in `app/Config/Registrar.php`, whichever namespace it has, found among the Registrars CodeIgniter applies) returns the key, so the shop's value stays whatever the order of the namespaces. The list is `IgniterShop\Core\Config\Registrar::SHOP_MAY_CHANGE`: the error view path, the session save path and the mail defaults. It is limited to plain defaults on purpose; `Security`, `Cookie`, the CSP, the filters and the rest of the table stay the platform's. Only the installation's own Registrar counts: a package's Registrar cannot take a value from the platform this way, and the platform's Registrar still runs the shop's method once more to read its keys, so keep it free of side effects.

    ```php
    // app/Config/Registrar.php
    public static function Exceptions(): array
    {
        return ['errorViewPath' => APPPATH . 'Views/errors'];
    }
    ```

    The shop's value is applied like any Registrar value, so `.env` (applied after every Registrar) still wins over it. Credentials, such as the SMTP password or host of the `Email` keys, belong in `.env`, not in a committed Registrar.

    How to change what the platform sets:

    - **A scalar not marked "shop wins":** `.env`, which is applied after every Registrar: `session.driver = …`, `honeypot.container = …`. A default written in the property of a config class does not help, because the Registrars run after the property defaults.
    - **A list** (the CSP lists, `allowedHostnames`, `proxyIPs`): the shop's Registrar already works, the platform appends to it. `.env` cannot do it: it only sets array elements that already exist and cannot add items.
    - **A CSP scalar with one or more sources** (`styleSrc`, `fontSrc`, `defaultSrc`): `.env` cannot hold several sources and trims the quotes around `'self'`. Add sources at runtime with `service('csp')->addStyleSrc(…)` (`addFontSrc()`, `addDefaultSrc()`), or assign the property in a constructor of `app/Config/ContentSecurityPolicy.php` after `parent::__construct()`, which runs the Registrars and `.env`.
    - **`globals.before` and `globals.after` of the filters:** neither a Registrar nor `.env` can change them. CSRF exemptions have their own list (`CsrfExempt()` returning `paths`, see `Config\CsrfExempt`). Other filters go on a path through `filters` with a key of your own, through `Filters::$required`, or through route filters. As a last resort, assign the property in a constructor of `app/Config/Filters.php` after `parent::__construct()`.
    - **Services:** `app/Config/Services.php` overrides a service; none of this applies to it.

    Do not rely on a Registrar of another package to run later: the order of the namespaces after the application's is Composer's and not part of any contract ([Architecture](architecture.md)). Weakening `Security`, `Cookie` or the CSP is a decision the platform keeps for itself; the keys marked "shop wins" are the whole list a shop can change from its Registrar ([#50](https://github.com/ignitershop/ignitershop/issues/50)); a key is added to it only after a decision on it.

2. **`.env`.** The key is the short class name **in lower case**, a dot and the property: `salesstats.chartDays = 14`, `cartreminders.enabled = true`. CodeIgniter lowercases the whole class name, so `salesStats.chartDays` is silently ignored. The fully qualified class name works as a prefix too (`IgniterShop\Orders\Config\SalesStats.chartDays`). Array elements are addressed by key (`feeds.feeds.google.token = …`), but only keys that already exist: `.env` cannot add entries to a list. `true` and `false` become booleans. `.env` is applied after the Registrars, so it wins.

3. **Settings in the admin.** Values marked **Settings** below are edited on an admin page and stored in the database with [codeigniter4/settings](https://github.com/codeigniter4/settings). `setting('Class.property')` returns the stored value and falls back to the config value, so the config (with its Registrar and `.env` overrides) is only the default until the form is saved. Code that reads such a value uses `setting()`, never `config()`. A few settings have no config property at all: `Shop.menu` (Content › Menu) is one.

## Kinds of values

The **Kind** column tells how a value is meant to be used:

| Kind | Meaning |
|---|---|
| (empty) | A plain setting: a limit, a path, a switch, a text. Set it in `.env` or the installation's Registrar. |
| class | One implementation of an interface, named by its class. Replace it with your own class (Registrar or `.env`). See [Extension points](extension-points.md). |
| registry | A list or map that domains, country packs, add-ons and the installation **add to** from their Registrar. A list is appended to; a map with string keys is merged by key, so the same key replaces one entry. Entries that take an `order` are sorted by it (lower first, 100 when left out), not by the order in which namespaces are discovered. |
| Settings | Editable in the admin and stored with codeigniter4/settings (see above). |

Only `BaseConfig` classes are listed. `Registrar`, `Routes`, `Services` and `Events` files are wiring, not settings. `Auth` and `AuthGroups` extend CodeIgniter Shield's configs: only the properties the platform sets are listed, the rest are Shield's. The domains Pages and Tax have no config class.

Paths shown as `WRITEPATH/…` and `FCPATH/…` are relative to CodeIgniter's `writable/` and `public/` folders. "see class" means the default is too long for the table; read it in the class.

## Account

### Account

`IgniterShop\Account\Config\Account` · `.env`: `account.<property>` · Registrar: `Account()`

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `sensitiveAttemptsPerMinute` | `int` | `5` |  | Password changes and deletion requests (the routes behind the `account-throttle` filter) one user may make per minute from one IP. |
| `recentOrders` | `int` | `5` |  | Orders on the dashboard. |
| `ordersPerPage` | `int` | `10` |  | Orders per page in the order history. |
| `navigation` | `array` | `[]` | registry | Entries other domains add to the account navigation from their Registrar (`Account()` returning `['navigation' => [...]]`; the list is appended). Each has a `key`, a `route`, a `label` and an optional `icon` (Tabler icon name for the phone menu, default `point`). |


## Admin

### Admin

`IgniterShop\Admin\Config\Admin` · `.env`: `admin.<property>` · Registrar: `Admin()` · see [Admin UI](admin-ui.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `name` | `string` | `''` |  | Name in the sidebar and the browser title. |
| `logo` | `string` | `''` | Settings | Logo in the sidebar instead of the name, a path relative to public/, e.g. 'assets/brand/logo.svg'. |
| `logoDark` | `string` | `''` | Settings | Optional logo for the dark theme, a path relative to public/. The sidebar shows it instead of $logo in the dark theme; empty: $logo is shown in both themes. Has no effect without $logo. |
| `primaryColor` | `string` | `"#066fd1"` |  | Primary colour (buttons, links, the active menu entry) as #rrggbb. |

### AdminMenu

`IgniterShop\Admin\Config\AdminMenu` · `.env`: `adminmenu.<property>` · Registrar: `AdminMenu()` · see [Admin UI](admin-ui.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `sections` | `array` | see class | registry | Sections in the order shown, with the language key of their title (null: no title). |
| `items` | `array` | see class | registry | Sidebar entries: section, label key, route, icon, active-match prefix, optional permission and order. |

### AdminSearch

`IgniterShop\Admin\Config\AdminSearch` · `.env`: `adminsearch.<property>` · Registrar: `AdminSearch()` · see [Admin UI](admin-ui.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `providers` | `array` | `[]` | registry | The groups of the search results, in this order: products, orders, customers, then the rest. |
| `actions` | `array` | `[]` | registry | Quick actions besides the sidebar entries, shown when nothing is typed and filtered as the user types. |
| `minLength` | `int` | `2` |  | Shortest query that is searched. |
| `maxLength` | `int` | `100` |  | Longer queries are cut to this length. |
| `perGroup` | `int` | `5` |  | Most results of one provider in the palette. |
| `perGroupPage` | `int` | `20` |  | Most results of one provider on the full results page. |

### Dashboard

`IgniterShop\Admin\Config\Dashboard` · `.env`: `dashboard.<property>` · Registrar: `Dashboard()` · see [Admin UI](admin-ui.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `cacheTtl` | `int` | `300` |  | Seconds the sales figures (KPIs, chart, top products) are cached. |
| `statsProvider` | `?string` | `null` | class | Where the sales figures, latest orders and low stock come from. |
| `noticeProviders` | `array` | `[]` | registry | Classes that put notices at the top of the dashboard. |


## Cart

### Cart

`IgniterShop\Cart\Config\Cart` · `.env`: `cart.<property>` · Registrar: `Cart()`

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `cookieName` | `string` | `"cart"` |  | Name of the cookie holding the cart's public id (ULID). |
| `lifetimeDays` | `int` | `90` |  | Days an untouched cart without an order is kept: the lifetime of the cookie and the age `cart:prune` deletes at. |
| `discountProvider` | `string` | `"IgniterShop\Cart\Libraries\NoDiscount"` | class | The discount step of CartCalculator. |
| `couponAttempts` | `int` | `10` |  | Coupon codes a visitor may try per window, counted per IP address and per session, so codes cannot be guessed by brute force. |
| `couponAttemptSeconds` | `int` | `600` |  | The window of $couponAttempts, in seconds. |
| `itemChanges` | `int` | `30` |  | Cart item changes (add, quantity change, remove) a visitor may make per window, counted per IP address and per session. |
| `itemChangeSeconds` | `int` | `60` |  | The window of $itemChanges, in seconds. |
| `inquiryLineProvider` | `?string` | `null` | class | Prices quote lines (cart_items.inquiry_id). |
| `productSummaryProvider` | `?string` | `null` | class | Photos and links of the cart's lines. |

### CartReminders

`IgniterShop\Cart\Config\CartReminders` · `.env`: `cartreminders.<property>` · Registrar: `CartReminders()` · see [Cart reminders](cart-reminders.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `enabled` | `bool` | `false` | Settings | Nothing is stored for reminders or sent while this is false. |
| `requireMarketingConsent` | `bool` | `true` | Settings | Only carts whose owner gave marketing consent (ticked at checkout, or on their customer record) get a reminder. |
| `delayHours` | `int` | `3` | Settings | Hours since the cart's last change before a reminder goes. |
| `maxAgeHours` | `int` | `72` | Settings | Carts untouched for longer than this many hours are left alone. |
| `secondReminderAfterHours` | `int` | `0` | Settings | Hours after the first reminder when a second one goes, if the cart is still open and unchanged. |
| `linkLifetimeHours` | `int` | `168` |  | Hours the "complete your order" link in the e-mail stays valid. |
| `batchSize` | `int` | `200` |  | Carts handled per run of cart:remind. |
| `statsDays` | `int` | `30` |  | Days counted by the dashboard card. |
| `mailQueue` | `string` | `"emails"` |  | Queue of the e-mails. |
| `imageWidth` | `int` | `80` |  | Width in pixels of the product images in the e-mail. |


## Catalog

### Catalog

`IgniterShop\Catalog\Config\Catalog` · `.env`: `catalog.<property>` · Registrar: `Catalog()` · see [Catalog import and export](catalog-import.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `sections` | `array` | `["IgniterShop\Catalog\Services\SettingsSection"]` | registry | Sections of the export besides categories, options and products. |
| `settings` | `array` | `[]` | registry | Settings the `settings` export section carries: `Class.property` => validation rules of an imported value. Opt-in; never list credentials. |
| `productExtensions` | `array` | `[]` | registry | Product extensions (`ProductExtensionInterface`): attributes another domain or an add-on adds to every product, with admin fields, copy, export, import and storefront values; `service('productExtensions')`. See [Product extensions](catalog-admin.md#product-extensions). |

### CategoryImages

`IgniterShop\Catalog\Config\CategoryImages` · `.env`: `categoryimages.<property>` · Registrar: `CategoryImages()` · see [Product list tools](catalog-admin.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `originalsPath` | `string` | `"WRITEPATH/media/categories/"` |  | Where uploaded originals are kept, outside the web root. |
| `publicPath` | `string` | `"FCPATH/media/categories/"` |  | Where the renditions are written, under public/. |
| `publicUrl` | `string` | `"media/categories/"` |  | URL path of publicPath, relative to the base URL. |
| `widths` | `array` | `[320,640,1200]` |  | Rendition widths: tiles on the home page and in the menu, and the large one for sharing (og:image). |

### ProductCsv

`IgniterShop\Catalog\Config\ProductCsv` · `.env`: `productcsv.<property>` · Registrar: `ProductCsv()` · see [Product list tools](catalog-admin.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `delimiter` | `string` | `";"` |  | Column separator of the export. |
| `maxBytes` | `int` | `2097152` |  | Largest file the import accepts, in bytes. |
| `maxRows` | `int` | `5000` |  | Most data rows (variants) the import accepts in one file. |
| `uploadPath` | `string` | `"WRITEPATH/uploads/product-csv/"` |  | Where an uploaded file waits between the preview and applying it. |

### ProductImages

`IgniterShop\Catalog\Config\ProductImages` · `.env`: `productimages.<property>` · Registrar: `ProductImages()` · see [Product list tools](catalog-admin.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `originalsPath` | `string` | `"WRITEPATH/media/products/"` |  | Where uploaded originals are kept, outside the web root. |
| `publicPath` | `string` | `"FCPATH/media/products/"` |  | Where the renditions are written, under public/. |
| `publicUrl` | `string` | `"media/products/"` |  | URL path of publicPath, relative to the base URL. |
| `maxBytes` | `int` | `10485760` |  | Largest accepted upload, in bytes. |
| `maxSide` | `int` | `8000` |  | Longest accepted side, in pixels. |
| `maxPixels` | `int` | `40000000` |  | Most pixels accepted, so decoding fits in memory (GD needs about 5 bytes a pixel, so 40 MP is about 200 MB). |
| `originalMaxSide` | `int` | `0` |  | Longest side the processed original is kept at; a larger upload is scaled down before it is turned upright, so GD never holds two full-size copies. 0 keeps the original at its own size (fine for uploads by staff; set it for uploads by the public). |
| `widths` | `array` | `[320,640,1280]` |  | Rendition widths. |
| `jpegQuality` | `int` | `82` |  | Quality of the JPEG renditions. |
| `webpQuality` | `int` | `80` |  | Quality of the WebP renditions. |
| `originalQuality` | `int` | `92` |  | Quality of the processed original. |

### RichText

`IgniterShop\Catalog\Config\RichText` · `.env`: `richtext.<property>` · Registrar: `RichText()` · see [Formatted descriptions](rich-text.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `renderer` | `string` | `"IgniterShop\Catalog\Libraries\MarkdownText"` | class | The renderer behind service('richText'). |
| `headingOffset` | `int` | `2` |  | Markdown headings are shifted down by this many levels, so "# Title" in a description becomes an <h3> under the page's <h1> and the "Description" <h2>. |
| `maxNesting` | `int` | `10` |  | Deepest nesting of lists and quotes, against pathological input. |

### Seo

`IgniterShop\Catalog\Config\Seo` · `.env`: `seo.<property>` · Registrar: `Seo()` · see [Product list tools](catalog-admin.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `suggester` | `string` | `"IgniterShop\Catalog\Libraries\DefaultMetaSuggester"` | class | Suggests the meta title and description when the admin leaves them empty. |
| `titleLength` | `int` | `60` |  | Longest title a search result shows without cutting it, in characters. |
| `descriptionLength` | `int` | `160` |  | Longest meta description a search result shows, in characters. |
| `siteName` | `string` | `''` |  | The site name added to titles ("Hats \| Shop"). |

### Stock

`IgniterShop\Catalog\Config\Stock` · `.env`: `stock.<property>` · Registrar: `Stock()` · see [Stock](stock.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `lowStockThreshold` | `int` | `2` |  | The "low stock" filter of the stock page shows tracked variants with this many pieces or fewer. |
| `perPage` | `int` | `50` |  | Variants per page of the stock page. |
| `historyLimit` | `int` | `50` |  | Movements shown on a variant's page. |
| `productSummaryLimit` | `int` | `10` |  | Movements shown in the summary on a product's page. |
| `referenceRoutes` | `array` | `{"order":"admin-order-show"}` | registry | Where a movement's reference links to in the admin: reference type => route name taking the reference id. |
| `maxLeadTimeDays` | `int` | `365` |  | The longest lead time of a made-to-order variant, in working days. |


## Checkout

### Checkout

`IgniterShop\Checkout\Config\Checkout` · `.env`: `checkout.<property>` · Registrar: `Checkout()` · see [Checkout countries](checkout.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `termsPageCode` | `string` | `"terms"` |  | Code of the terms page (Pages domain); without a published terms page nobody can place an order. |
| `infoPageCodes` | `array` | `["privacy","withdrawal","complaints"]` |  | Codes of the pages linked below the terms checkbox for information, in this order; a page that is not published is left out. |
| `attemptsPerMinute` | `int` | `10` |  | Order attempts (POST checkout) one IP address may make per minute. |
| `updatesPerMinute` | `int` | `30` |  | Requests one IP address may make per minute to each of the checkout form's background POSTs (methods, pickup point, contact). |
| `defaultCountry` | `string` | `''` |  | Country preselected on an empty form (ISO 3166-1 alpha-2). |
| `countries` | `array` | `[]` |  | Countries offered in the address forms (ISO 3166-1 alpha-2), in this order; names come from intl in the visitor's language. |
| `onlinePaymentLogos` | `array` | `["visa","mastercard","applepay","google-pay"]` |  | Card and wallet logos shown next to an online payment method, file names from the Tabler payment logos (public/assets/vendor/tabler/payments). |
| `paymentIcons` | `array` | `{"bank_transfer":"building-bank","cash_on_delivery":"cash"}` |  | Icon of an offline payment method by its code (Tabler Icons, outline). |


## Consent

### Consent

`IgniterShop\Consent\Config\Consent` · `.env`: `consent.<property>` · Registrar: `Consent()` · see [Cookie consent and measuring](consent.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `cookieName` | `string` | `"consent"` |  | Name of the first-party cookie that holds the visitor's choice. |
| `lifetimeDays` | `int` | `180` |  | Days a choice is kept before the banner asks again. |
| `version` | `int` | `1` | Settings | Raised in the admin to ask every visitor again (new tools, new purposes). |
| `ga4Ids` | `string` | `''` | Settings | Google Analytics 4 measurement ids (G-…), comma-separated. |
| `googleAdsId` | `string` | `''` | Settings | Google Ads conversion id (AW-…). |
| `metaPixelId` | `string` | `''` | Settings | Meta (Facebook, Instagram) pixel id, digits. |
| `umamiSrc` | `string` | `''` | Settings | Umami script URL (https://…/script.js) and website id (UUID). |
| `umamiWebsiteId` | `string` | `''` | Settings | Umami website id (UUID), used with umamiSrc. |
| `googleRegionalOrigins` | `array` | `[]` | registry | Google country domains (`https://www.google.<TLD>`) Google Ads sends to besides www.google.com, added to img-src and connect-src; country packs append theirs. |


## Core

### Calendar

`IgniterShop\Core\Config\Calendar` · `.env`: `calendar.<property>` · Registrar: `Calendar()` · see [Working days](working-days.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `driver` | `string` | `"IgniterShop\Core\Libraries\WeekendCalendar"` | class | The calendar: a WorkingDayCalendarInterface created without constructor arguments. |
| `weekendDays` | `string` | `"6,7"` |  | Weekend days as ISO-8601 numbers (1 Monday … 7 Sunday), separated by commas: Saturday and Sunday by default, `5,6` for a Friday and Saturday weekend (`.env`: `calendar.weekendDays = 5,6`). |

### ContentSecurity

`IgniterShop\Core\Config\ContentSecurity` · `.env`: `contentsecurity.<property>` · Registrar: `ContentSecurity()` · see [Extending the layouts](layout-extensions.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `sourceProviders` | `array` | `[]` | registry | Classes adding third-party origins to the Content-Security-Policy (`order` optional). |

### CsrfExempt

`IgniterShop\Core\Config\CsrfExempt` · `.env`: `csrfexempt.<property>` · Registrar: `CsrfExempt()` · see [Architecture](architecture.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `paths` | `array` | see class | registry | Paths the global CSRF filter skips (probes, feeds, downloads, webhooks that verify a signature). |

### PrivatePaths

`IgniterShop\Core\Config\PrivatePaths` · `.env`: `privatepaths.<property>` · Registrar: `PrivatePaths()` · see [Architecture](architecture.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `paths` | `array` | see class | registry | First path segments of private pages (cart, checkout, sign-in, account, orders, wishlist, withdrawal, complaint, admin). They get `X-Robots-Tag: noindex, nofollow` (unless the page sets its own), also under each language prefix, and stay crawlable so the header is seen. |
| `disallow` | `array` | `['admin']` | registry | Paths robots.txt forbids, as written (no language prefixes). Add a path only once it is out of the index: a crawler never reads a noindex on a forbidden URL. |

### Currency

`IgniterShop\Core\Config\Currency` · `.env`: `currency.<property>` · Registrar: `Currency()` · see [Domain model](domain-model.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `code` | `string` | `"EUR"` |  | ISO 4217 code of the shop's prices (EUR, CZK, PLN, GBP, ...). Set it before the first order. |
| `symbol` | `string` | `''` |  | Symbol shown with amounts; empty: the one CLDR has for the code in the page's locale (€, Kč, zł, £). |

### Dev

`IgniterShop\Core\Config\Dev` · `.env`: `dev.<property>` · Registrar: `Dev()`

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `host` | `string` | `"shop.test"` |  | Host name of the local development site, without scheme or port (`.env`: `dev.host = myshop.test`, or the installation's Registrar). |
| `users` | `array<string, list<string>>` | `["superadmin" => ["superadmin"], "admin" => ["admin"], "customer" => ["customer"]]` |  | The dev users, user name => their groups, each signing in as `<name>@<host>`, or `<name>@<host>.test` when that is not a valid address (`Dev::email()`). The seeder creates the missing ones and never touches an existing account with such an address; only an account in its listed groups is offered for one-click login. |

### ErrorPages

`IgniterShop\Core\Config\ErrorPages` · `.env`: `errorpages.<property>` · Registrar: `ErrorPages()` · see [Building a shop](building-a-shop.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `backgroundColor` | `string` | `"#ffffff"` |  | Page background of the 404 and production 500 page, a hex colour. |
| `textColor` | `string` | `"#1c1917"` |  | Colour of the title and the shop name, a hex colour. |
| `mutedColor` | `string` | `"#57534e"` |  | Colour of the message and the status code, a hex colour. Keep at least 4.5:1 against the background or the card. |
| `accentColor` | `string` | `"#1c1917"` |  | Background of the "Back to the home page" button, a hex colour. |
| `buttonTextColor` | `string` | `"#ffffff"` |  | Text colour of the button, a hex colour. |
| `font` | `string` | `''` |  | Font stack (web-safe fonts, names with spaces in single or double quotes, at most 200 characters; in `.env` wrap the value in quotes and use the other kind inside: `errorpages.font = "'Trebuchet MS', sans-serif"`). Empty: the system font. |
| `fonts` | `array` | `[]` | registry | Web fonts from the shop's own static files, written as `@font-face` with `font-display: swap`: a list of `['family' => 'PT Serif', 'weight' => 400, 'style' => 'normal', 'url' => 'assets/vendor/fonts/pt-serif/pt-serif-latin-ext-400-normal.woff2']` (`weight`: 100 to 900, `normal` or `bold`; `style`: `normal` or `italic`; `url`: a `.woff2`, `.woff`, `.ttf` or `.otf` file under `public/`, never an address on another site). An invalid entry is skipped; with a missing file the font stack takes over. |
| `headingFont` | `string` | `''` |  | Font stack of the status code and the title, like `font`. Empty: the body font. |
| `headingCase` | `string` | `"none"` |  | `none` or `uppercase`, for the status code and the title. |
| `cardColor` | `string` | `''` |  | Background of a card around the message (the logo stays above it), a hex colour. Empty: no card. |
| `borderColor` | `string` | `"#e7e5e4"` |  | Border colour of the card, a hex colour. |
| `buttonRadius` | `string` | `".25rem"` |  | Corner radius of the button: `0`, or a number with `px`, `rem` or `em`. |
| `buttonShadowColor` | `string` | `''` |  | Colour of the button's offset shadow (`4px 4px 0 <colour>`), a hex colour. Empty: no shadow. |

A value that is not valid falls back to the default. The web fonts are the one thing the page loads, from the shop's own static files only; the page does not wait for them and still works when a file is missing. The page also shows the shop's logo (the one in Settings › Shop, which is cached with the name when the settings are saved, else `Shop::$logo`; a picture under `public/`, with `$logoWidth` and `$logoHeight` as its largest size) in place of the shop's name when it is set; the page never reads the database, the session or the asset bundles.

### Install

`IgniterShop\Core\Config\Install` · `.env`: `install.<property>` · Registrar: `Install()` · see [Base data of a new shop](install-data.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `seeders` | `array` | see class | registry | Seeders `app:init` runs, in list order. Keyed entries (`tax`, `payments`, `shipping`, `legalPages`) are replaced by key, other entries appended. |

### ShopLayout

`IgniterShop\Core\Config\ShopLayout` · `.env`: `shoplayout.<property>` · Registrar: `ShopLayout()` · see [Extending the layouts](layout-extensions.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `headCells` | `array` | `[]` | registry | View cells (`Class::method`) rendered at the end of <head>, after the page's own head section and before the stylesheets and scripts. |
| `bodyCells` | `array` | `[]` | registry | View cells rendered at the end of <body>, after the footer and before the scripts. |
| `scriptProviders` | `array` | `[]` | registry | Classes that add scripts after the platform's own storefront scripts (ShopScriptsBundle). |

### Slots

`IgniterShop\Core\Config\Slots` · `.env`: `slots.<property>` · Registrar: `Slots()` · see [Page slots](slots.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `cells` | `array` | `[]` | registry | View cells rendered in named page slots, by `order`. |
| `disabled` | `array` | `[]` | registry | Cells (`Class::method`) the installation's Registrar leaves out, see [Switching a cell off](slots.md#switching-a-cell-off). |

### Texts

`IgniterShop\Core\Config\Texts` · `.env`: `texts.<property>` · Registrar: `Texts()` · see [Country packs](country-packs.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `overrides` | `array` | `[]` | registry | Namespaces whose language files override the platform's, in the order they are applied. |


## Customers

### Customers

`IgniterShop\Customers\Config\Customers` · `.env`: `customers.<property>` · Registrar: `Customers()` · see [Customers and business identifiers](customers.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `perPage` | `int` | `25` |  | Customers per page in the admin list. |
| `listColumns` | `array` | `[]` | registry | Columns other domains add to the admin list: classes implementing CustomerListColumnsInterface, each a class name or `['class' => Name::class, 'order' => 10]`. |
| `businessIdFormats` | `array` | `[]` | registry | The format of the business identifiers (company, tax and VAT id) by country: ISO 3166-1 alpha-2 code => class. |
| `postalCodePatterns` | `array` | `[]` | registry | Postal code formats by country: ISO 3166-1 alpha-2 code => regular expression for the whole value, written so that it works in PHP and in the browser (no delimiters, no anchors), e.g. '\d{5}'. |


## Discounts

### Discounts

`IgniterShop\Discounts\Config\Discounts` · `.env`: `discounts.<property>` · Registrar: `Discounts()` · see [Discounts](discounts.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `stackingPolicy` | `string` | `"IgniterShop\Discounts\Libraries\BestSingleDiscount"` | class | Decides which of the discounts a cart qualifies for apply together. |
| `discountMadeToMeasure` | `bool` | `false` |  | Whether made-to-measure quote lines (cart_items.inquiry_id) can be discounted. |
| `releaseOnCancel` | `bool` | `true` |  | Whether cancelling an order gives its discount uses back, so a cancelled order does not count against usage limits. |
| `perPage` | `int` | `25` |  | Rows per page in the admin list. |


## Feeds

### Feeds

`IgniterShop\Feeds\Config\Feeds` · `.env`: `feeds.<property>` · Registrar: `Feeds()` · see [Product feeds](feeds.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `feeds` | `array` | see class | registry | The feeds, served at `feeds/<id>.xml`: id => class (a `FeedInterface`), enabled, optional token. |
| `maxAge` | `int` | `3600` |  | Seconds a generated feed is served from the cache. |
| `cachePath` | `string` | `"WRITEPATH/cache/feeds/"` |  | Where generated feeds and their statistics are kept. |
| `brand` | `string` | `''` |  | Brand of the products (`g:brand` and its equivalent in other formats). |
| `currency` | `string` | `''` |  | ISO 4217 currency of the prices. |
| `locale` | `string` | `''` |  | Locale of the texts and product URLs. |
| `colourOptions` | `array` | `["colour","color"]` |  | Option codes whose value is the colour of a variant (`g:color`). |
| `backorderDays` | `int` | `14` |  | Days until a variant on backorder ships (`FeedItem::$deliveryDays`, Google's availability_date). |
| `batchSize` | `int` | `200` |  | Products read from the database at a time. |
| `skippedExamples` | `int` | `20` |  | Skipped variants listed by SKU per reason in the admin. |


## Inquiries

### Inquiries

`IgniterShop\Inquiries\Config\Inquiries` · `.env`: `inquiries.<property>` · Registrar: `Inquiries()` · see [Inquiries and quotes](inquiries.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `types` | `array` | `[]` | registry | The request types (`InquiryTypeInterface`); the platform registers none, an add-on or an installation's package appends its own. |
| `numberPrefix` | `string` | `"Q"` |  | What inquiry and quote numbers start with, before the year and the counter: Q2026000001. |
| `maxQuantity` | `int` | `50` |  | Most pieces in one request (a type's rules may allow more). |
| `maxPhotos` | `int` | `3` |  | Photos or sketches per request. |
| `attemptsPerMinute` | `int` | `5` |  | POSTs per minute and IP address on the public forms (request, accept). |
| `anonymousPerHour` | `?int` | `30` | Settings | Most requests from visitors who are not signed in, shop-wide, in the last hour; `null` turns it off. Requests › Settings. |
| `anonymousPerDay` | `?int` | `100` | Settings | The same in the last 24 hours. Requests › Settings. |
| `perEmailPerDay` | `?int` | `3` | Settings | Most requests with the same e-mail address in the last 24 hours; `null` turns it off. Requests › Settings. |
| `closedPhotoDays` | `?int` | `30` | Settings | Days after a request without an order was declined or expired until `inquiries:prune` deletes its photos; `null` keeps them. Requests › Settings. |
| `photoRetentionDays` | `?int` | `180` | Settings | Days after a request without an order was received until `inquiries:prune` deletes its photos; `null` keeps them. Requests › Settings. |
| `mailQueue` | `string` | `"emails"` |  | Queue of the e-mails. |
| `perPage` | `int` | `25` |  | Records per page in the admin list. |
| `defaultValidityDays` | `int` | `14` |  | Default validity of a quote, in days. |
| `maxValidityDays` | `int` | `90` |  | Longest validity of a quote, in days. |
| `maxProductionDays` | `int` | `250` |  | Longest production time of a quote, in working days. |
| `photoPath` | `string` | `"WRITEPATH/inquiries/"` |  | Photos: stored outside the web root, re-encoded as JPEG the same way as complaint photos (IgniterShop\Returns\Libraries\ComplaintPhotos). |
| `photoMaxBytes` | `int` | `10485760` |  | Largest accepted photo, in bytes. |
| `photoMaxSide` | `int` | `8000` |  | Longest accepted side of a photo, in pixels. |
| `photoMaxPixels` | `int` | `24000000` |  | Most pixels accepted in a photo. The form is public: 24 MP decodes to about 100-120 MB in GD (4-5 bytes a pixel); the photo is scaled down to photoStoredSide before any other step. |
| `photoStoredSide` | `int` | `2000` |  | Longest side of the stored photo; larger ones are scaled down. |
| `photoQuality` | `int` | `85` |  | JPEG quality of the stored photo. |


## Invoices

### Invoices

`IgniterShop\Invoices\Config\Invoices` · `.env`: `invoices.<property>` · Registrar: `Invoices()` · see [Invoices](invoices.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `numberPrefixes` | `array` | `{"invoice":"INV","credit_note":"CN"}` |  | Number prefixes per document type. |
| `issueOnShipment` | `array` | `["cash_on_delivery"]` |  | Offline payment methods (codes) whose invoice is issued when the order ships instead of when it is paid: the customer pays on delivery. |
| `paymentQrMethods` | `array` | `["bank_transfer"]` |  | Payment methods (codes) whose unpaid invoices carry a payment QR code with the payable amount, when a provider in `Payments::$qrProviders` supports the payment. |
| `dueDays` | `int` | `7` |  | Days until an invoice that is not paid yet is due (cash on delivery). |
| `storagePath` | `string` | `"WRITEPATH/invoices"` |  | Where the PDF and XML files are kept. |
| `mailQueue` | `string` | `"emails"` |  | Queue the invoice e-mails are pushed to (the same worker as orders). |
| `customerMail` | `bool` | `true` |  | Whether the shop e-mails issued documents to the customer with the PDF. |
| `detailCards` | `array` | `[]` | registry | Extra cards in the side column of the admin invoice detail, in this order. |
| `perPage` | `int` | `25` |  | Invoices per page in the admin list. |
| `einvoiceRequirement` | `string` | `"IgniterShop\Invoices\Libraries\NoEInvoiceRequirement"` | class | Decides whether a document must also be a structured e-invoice (EN 16931, Peppol BIS Billing 3.0). |
| `einvoiceExporter` | `string` | `"IgniterShop\Invoices\Libraries\UblInvoiceExporter"` | class | Turns a document's snapshot into the e-invoice file. |
| `endpointScheme` | `string` | `''` |  | Peppol electronic address scheme (EAS) of the endpoint ids, which are the parties' VAT ids (or tax ids when they have none), e.g. 9930 for a German VAT number. |
| `einvoiceTransport` | `string` | `"IgniterShop\Invoices\Libraries\NullEInvoiceTransport"` | class | Sends e-invoices to a Peppol access point. |


## Languages

### Languages

`IgniterShop\Languages\Config\Languages` · `.env`: `languages.<property>` · Registrar: `Languages()` · see [Languages](languages.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `enabled` | `array` | `[]` | Settings | Enabled languages besides the default one. |
| `coverageProviders` | `array` | `[]` | registry | Classes that count the records without a translation in a language. |


## Mail

### Mail

`IgniterShop\Mail\Config\Mail` · `.env`: `mail.<property>` · Registrar: `Mail()` · see [Mail](mail.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `provider` | `string` | `"env"` | Settings | The provider in use, a key of $providers. |
| `providers` | `array` | see class | registry | Providers offered in the admin: id => class. |
| `host` | `string` | `''` | Settings | SMTP server, for providers that ask for one. |
| `port` | `int` | `587` | Settings | SMTP port. |
| `encryption` | `string` | `"tls"` | Settings | `tls` (STARTTLS), `ssl` (implicit TLS, usually port 465) or `none`. |
| `username` | `string` | `''` | Settings | SMTP login. |
| `password` | `string` | `''` | Settings | The SMTP password, encrypted with the app's encryption key (Libraries\SecretCipher). |
| `heloHostname` | `string` | `''` | Settings | The name the shop gives in the SMTP greeting (EHLO); the `env` provider uses it too. Empty: the host of `app.baseURL`. |
| `fromEmail` | `string` | `''` | Settings | Sender. |
| `fromName` | `string` | `''` | Settings | Sender name. |
| `replyTo` | `string` | `''` | Settings | Where customers' replies go. |
| `emailHelpLine` | `bool` | `false` |  | Whether customer e-mails (not the staff's) have the help line under the card, "Questions? Just reply to this e-mail.", and the account dashboard has a line inviting the customer to reply to any e-mail. |
| `emailSocialUrl` | `string` | `''` |  | Address of the social link under the card of customer e-mails (an http(s) URL), shown with the label `Mail.email.social.label`. |
| `emailSignatureFont` | `string` | `"'Brush Script MT', 'Segoe Script', cursive"` |  | Font stack of the signature: web-safe script fonts, names with spaces in single quotes, at most 200 characters. |
| `emailFooterLinks` | `bool` | `false` |  | Links to the terms, the returns and the contact pages in the footer of customer e-mails, when those pages are published. |
| `linkProviders` | `array` | `[]` | registry | Classes that supply the footer links. |
| `timeout` | `int` | `10` |  | Seconds to wait for the SMTP server. |
| `emailAccentColor` | `string` | `"#1c1917"` |  | Background of the main button in e-mails (Views/Email/frame), a hex colour. |
| `emailLogo` | `string` | `''` |  | A raster logo (PNG, JPEG) for the header of e-mails, in place of the shop's name: an absolute URL, or a path on this site, which is made absolute. Empty: the name as text. |
| `emailLogoWidth` | `int` | `160` |  | Width of `emailLogo` in pixels (24 to 600). |
| `emailBackgroundColor` | `string` | `"#f5f5f4"` |  | Colour of the page behind the card in e-mails, a hex colour. |
| `emailCardColor` | `string` | `"#ffffff"` |  | Colour of the card, a hex colour. |
| `emailBorderColor` | `string` | `"#e7e5e4"` |  | Colour of the card's border (and of the line above the sign-in e-mails' details block), a hex colour. |
| `emailTextColor` | `string` | `"#1c1917"` |  | Text colour, a hex colour. |
| `emailMutedColor` | `string` | `"#78716c"` |  | Colour of the muted text in the footer and in the sign-in e-mails' details block, a hex colour. |
| `emailBarColor` | `string` | `''` |  | A bar across the top of the card, a hex colour. Empty: no bar. |
| `emailButtonTextColor` | `string` | `"#ffffff"` |  | Text colour of the main button (`emailAccentColor` is its background). |
| `emailFont` | `string` | `"Helvetica, Arial, sans-serif"` |  | Font stack of the e-mails (web-safe fonts only). |
| `emailHeadingFont` | `string` | `''` |  | Font stack of the headings and the header's name. Empty: `emailFont`. |

CodeIgniter's own `Config\Email` (`.env`: `email.*`) is where the default `env` provider reads its connection. The platform sets `mailType = html` everywhere and a local mail catcher (SMTP `localhost:2525`, sender `shop@example.test`) only in the development environment; production must set `email.*` or pick a provider in the admin. See [Mail](mail.md#defaults-per-environment).


## Media

### Media

`IgniterShop\Media\Config\Media` · `.env`: `media.<property>` · Registrar: `Media()` · see [Media](media.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `store` | `string` | `"IgniterShop\Media\Libraries\LocalFileStore"` | class | Where the files are kept: a FileStoreInterface class. |
| `path` | `string` | `"WRITEPATH/media-files/"` |  | Root of the local store, outside the web root. |
| `maxBytes` | `int` | `26214400` |  | Largest accepted file, in bytes. |
| `allowed` | `string` | see class |  | Accepted extensions, comma-separated: a subset of $types. |
| `types` | `array` | see class |  | Every type the domain knows, by the MIME type read from the content (finfo): the extension the stored file gets. |
| `sources` | `array` | `[]` | registry | Owners of files, by the `source` stored with each file: a MediaSourceInterface class that decides who may see and manage them. |
| `publicMaxAge` | `int` | `3600` |  | How long browsers and proxies may keep a public file, in seconds. |


## Orders

### Orders

`IgniterShop\Orders\Config\Orders` · `.env`: `orders.<property>` · Registrar: `Orders()` · see [Order management in the admin](order-management.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `mailQueue` | `string` | `"emails"` |  | Queue the order e-mails are pushed to. |
| `statusMails` | `array` | `["shipped","cancelled"]` |  | Status changes the customer gets an e-mail about: those with a template (`shipped`, `cancelled`, `processing`). |
| `mailItemImages` | `bool` | `false` |  | Order e-mails show a small picture in each item row (the variant's or the product's first image). |
| `mailItemImageWidth` | `int` | `64` |  | Width in pixels of those pictures. |
| `mailProgress` | `bool` | `false` |  | Order e-mails show the steps of the order (received, paid, being prepared, shipped) with the current one highlighted. |
| `linkLifetimeDays` | `?int` | `90` | Settings | Days a signed order link (order page, invoices, pay button, withdrawal and complaint forms) stays valid after it was made; null or 0: never expires. An expired link offers a new one by e-mail. Orders › Settings. |
| `linkResendCooldown` | `int` | `300` |  | Seconds between two new links e-mailed for one order from the expired-link page. |
| `linkResendDailyLimit` | `int` | `5` |  | New links e-mailed for one order a day at most. |
| `linkResendsPerHour` | `int` | `10` |  | Requests for a new link per client an hour. |
| `perPage` | `int` | `25` |  | Orders per page in the admin list. |
| `lowStockThreshold` | `int` | `2` |  | Low-stock alert: the seller gets one e-mail when an order takes a tracked variant from above this many pieces to this many or fewer. |
| `paymentAttemptsPerMinute` | `int` | `10` |  | Online payments: requests per minute and IP to start a payment or to come back from the gateway. |
| `paymentReturnLifetime` | `int` | `7200` |  | Seconds after starting a payment during which the same browser, coming back from the gateway, is taken to its order page. |
| `notificationsPerMinute` | `int` | `120` |  | Gateway notifications accepted per minute and IP address. |
| `notificationMaxBytes` | `int` | `65536` |  | Largest gateway notification body accepted, in bytes. |
| `noteMaxLength` | `int` | `2000` |  | Longest internal note on an order, in characters. |
| `bulkLimit` | `int` | `100` |  | Most orders one bulk action of the admin list (status change, packing slips, pick list) takes at once. |
| `unpaidOrderLifetime` | `?int` | `14` | Settings | Days after which `orders:release-unpaid` cancels a pending, unpaid order whose payment method requires prepayment, returning its stock; null or 0 turns it off. Orders › Settings. |

### SalesStats

`IgniterShop\Orders\Config\SalesStats` · `.env`: `salesstats.<property>` · Registrar: `SalesStats()` · see [Admin UI](admin-ui.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `bankTransferMethods` | `array` | `["bank_transfer"]` |  | Payment methods paid by bank transfer: their pending orders are the "unpaid bank transfers" and are not counted as ready to ship. |
| `chartDays` | `int` | `30` |  | Days shown in the revenue chart, today included. |
| `lowStockLimit` | `int` | `10` |  | Rows in the dashboard low-stock list. |
| `topProductsLimit` | `int` | `5` |  | Rows in the dashboard top products list. |
| `latestOrdersLimit` | `int` | `8` |  | Rows in the dashboard latest orders list. |


## Payments

### Payments

`IgniterShop\Payments\Config\Payments` · `.env`: `payments.<property>` · Registrar: `Payments()` · see [Payments](payments.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `bankIban` | `string` | `''` |  | IBAN shown for bank transfers when Settings › Company details has none, set in `.env`, never in code. While both are empty, bank transfer is not offered and the dashboard says so. |
| `bankBic` | `string` | `''` |  | BIC of the bank account, set in `.env`. |
| `bankBeneficiary` | `string` | `''` |  | Account holder name, set in `.env`. |
| `bankTransferDueDays` | `int` | `7` |  | Days the customer has to pay a bank transfer. |
| `reference` | `string` | `"IgniterShop\Payments\Libraries\OrderNumberReference"` | class | How the payment reference of an order is derived: what the customer quotes with a bank transfer and what a gateway gets as its reference. |
| `drivers` | `array` | `{"bank_transfer":"IgniterShop\Payments\Drivers\BankTransfer","cash_on_delivery":"IgniterShop\Payments\Drivers\CashOnDelivery"}` | registry | Payment drivers by code => class; `payment_methods.driver` stores the code. Only these can be chosen in the admin or used at checkout; see [Payments](payments.md). |
| `qrProviders` | `array` | `[]` | registry | Payment QR standards for bank transfers, in order of preference: the first provider that supports a payment draws its code on the order page, in the confirmation e-mail and on the invoice. |


## Returns

### Returns

`IgniterShop\Returns\Config\Returns` · `.env`: `returns.<property>` · Registrar: `Returns()` · see [Withdrawals and complaints](returns.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `complaintNumberPrefix` | `string` | `"C"` |  | What complaint numbers start with, before the year and the counter: C2026000001. |
| `withdrawalDays` | `int` | `14` |  | Days the consumer has to withdraw, counted from delivery: 14 in the EU, a shop may give more. |
| `goodsReturnDays` | `int` | `14` |  | Days the consumer has to send the goods back after withdrawing, as the confirmation says (14 in the EU). |
| `refundDays` | `int` | `14` |  | Days the seller has to refund the payment after receiving the withdrawal, as the confirmation says (14 in the EU). |
| `deliveryBufferDays` | `int` | `5` |  | Calendar days added to the shipped date when the order was never marked completed, to cover the transit: the period runs from delivery, and starting it later than the law requires is always safe. |
| `complaintDays` | `int` | `30` |  | Days the seller has to handle a complaint, from its submission. |
| `refundShippingOnFullWithdrawal` | `bool` | `true` |  | Whether a withdrawal from the whole order also refunds the delivery cost the order paid, as EU consumer law requires; a partial withdrawal never does. |
| `cardPaymentMethods` | `array` | `[]` |  | Payment methods refunded to the card they were paid with, so the withdrawal form does not ask for a bank account. |
| `accessLifetime` | `int` | `7200` |  | Seconds a visitor who proved access to an order (signed link, or order number and e-mail) may use the withdrawal and complaint forms. |
| `attemptsPerMinute` | `int` | `10` |  | POSTs per minute and IP address on the public forms. |
| `mailQueue` | `string` | `"emails"` |  | Queue of the e-mails. |
| `perPage` | `int` | `25` |  | Records per page in the admin lists. |
| `photoMaxCount` | `int` | `5` |  | Most photos on one complaint; the limits below apply to each file. |
| `photoPath` | `string` | `"WRITEPATH/complaints/"` |  | Complaint photos: stored outside the web root, re-encoded as JPEG. |
| `photoMaxBytes` | `int` | `10485760` |  | Largest accepted photo, in bytes. |
| `photoMaxSide` | `int` | `8000` |  | Longest accepted side of a complaint photo, in pixels. |
| `photoMaxPixels` | `int` | `24000000` |  | Most pixels accepted in a complaint photo. The form is public: 24 MP decodes to about 100-120 MB in GD (4-5 bytes a pixel); the photo is scaled down to photoStoredSide before any other step, so no second full-size copy is made. |
| `photoStoredSide` | `int` | `2000` |  | Longest side of the stored photo; larger photos are scaled down. |
| `photoQuality` | `int` | `85` |  | JPEG quality of the stored complaint photo. |


## Reviews

### ReviewPhotos

`IgniterShop\Reviews\Config\ReviewPhotos` · `.env`: `reviewphotos.<property>` · Registrar: `ReviewPhotos()` · see [Reviews](reviews.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `originalsPath` | `string` | `"WRITEPATH/media/reviews/"` |  | Where uploaded originals are kept, outside the web root. |
| `publicPath` | `string` | `"FCPATH/media/reviews/"` |  | Where the renditions of approved reviews are, under public/; those of pending and rejected reviews are kept in originalsPath. |
| `publicUrl` | `string` | `"media/reviews/"` |  | URL path of publicPath, relative to the base URL. |
| `rejectedPhotoDays` | `?int` | `30` |  | Days after a review was rejected until `reviews:prune-photos` deletes its photos; null or 0 keeps them. |
| `maxPixels` | `int` | `24000000` |  | Anyone with a review link can upload, so the limit is tighter than for product images: 24 MP decodes to about 100-120 MB in GD (4-5 bytes a pixel). |
| `originalMaxSide` | `int` | `2560` |  | Longest side the original is kept at; the photo is scaled down to it before it is turned upright or flattened, so a second buffer stays small. |
| `widths` | `array` | `[320,1280]` |  | Rendition widths: the thumbnail under the review and the full view. |

### Reviews

`IgniterShop\Reviews\Config\Reviews` · `.env`: `reviews.<property>` · Registrar: `Reviews()` · see [Reviews](reviews.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `requestsEnabled` | `bool` | `false` | Settings | Whether `reviews:request` e-mails customers a link to review what they bought. |
| `requireMarketingConsent` | `bool` | `true` | Settings | Ask only customers with marketing consent (customers.marketing_consent_at). |
| `requestDelayDays` | `int` | `7` | Settings | Days after the order was completed (or, when it never was, shipped) before the customer is asked for a review. |
| `requestMaxAgeDays` | `int` | `60` | Settings | Orders delivered longer ago than this are never asked, so switching the requests on does not e-mail the whole order history. |
| `requestBatch` | `int` | `200` |  | Most review requests queued per run of `reviews:request`. |
| `linkLifetimeDays` | `int` | `60` |  | Days the signed review link in the e-mail stays valid. |
| `autoApprove` | `bool` | `false` | Settings | Publish a review at once instead of waiting for the staff. |
| `attemptsPerMinute` | `int` | `10` |  | Review POSTs per minute and IP address. |
| `nameMaxLength` | `int` | `60` |  | Longest reviewer name, in characters. |
| `titleMaxLength` | `int` | `120` |  | Longest review title, in characters. |
| `bodyMinLength` | `int` | `10` |  | Shortest review text, in characters. |
| `bodyMaxLength` | `int` | `5000` |  | Longest review text, in characters. |
| `replyMaxLength` | `int` | `5000` |  | Longest staff reply, in characters. |
| `maxPhotos` | `int` | `3` |  | Photos a customer may add to a review (JPEG, PNG or WebP, limits in Config\ReviewPhotos). |
| `perPage` | `int` | `5` |  | Reviews per page on the product page ("load more") and in the admin. |
| `adminPerPage` | `int` | `25` |  | Reviews per page in the admin list. |
| `mailQueue` | `string` | `"emails"` |  | Queue of the e-mails. |


## Search

### Search

`IgniterShop\Search\Config\Search` · `.env`: `search.<property>` · Registrar: `Search()` · see [Search](search.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `enabled` | `bool` | `false` |  | Turns the registered engine on; off, the storefront searches the database and nothing is indexed. |
| `engine` | `string` | `"IgniterShop\Search\Libraries\DatabaseEngine"` | class | The search engine; an engine add-on (e.g. `ignitershop/meilisearch`) sets its own. |
| `host` | `string` | `''` |  | The engine's base URL; an engine add-on sets its default. |
| `apiKey` | `string` | `''` |  | The engine's API key. |
| `indexPrefix` | `string` | `"shop_"` |  | Prepended to every index uid, so several apps or environments can share one engine. |
| `minQueryLength` | `int` | `2` |  | Shortest query that is searched. |
| `suggestLimit` | `int` | `6` |  | Hits in the live results under the header search field. |
| `requestsPerMinute` | `int` | `120` |  | Searches (the results page and the live results) one IP address may make per minute. |
| `batchSize` | `int` | `500` |  | Documents per request when (re)indexing. |
| `connectTimeout` | `float` | `1` |  | Seconds to wait for a connection; a storefront request must never hang on the search engine. |
| `timeout` | `float` | `3` |  | Seconds to wait for a search answer. |
| `unavailableFor` | `int` | `30` |  | After a failed call the shop stays on the database fallback for this many seconds instead of waiting for a timeout on every page. |
| `queue` | `string` | `"search"` |  | Queue of the index jobs (`php spark queue:work search`). |
| `indexers` | `array` | `[]` | registry | Registered indexers, one per searchable entity type. |


## Settings

### Seller

`IgniterShop\Settings\Config\Seller` · `.env`: `seller.<property>` · Registrar: `Seller()` · see [Seller settings](seller-settings.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `companyName` | `string` | `''` | Settings | Legal name of the seller. |
| `companyId` | `string` | `''` | Settings | Company (register) id, in the format of the seller's country. |
| `taxId` | `string` | `''` | Settings | Tax id. |
| `vatId` | `?string` | `null` | Settings | VAT id, null when the seller is not a VAT payer. |
| `street` | `string` | `''` | Settings | Street and number of the seller's address. |
| `city` | `string` | `''` | Settings | City of the seller's address. |
| `zip` | `string` | `''` | Settings | Postal code of the seller's address. |
| `countryCode` | `string` | `''` | Settings | ISO 3166-1 alpha-2. |
| `email` | `string` | `''` | Settings | Seller's e-mail: shown to customers and the recipient of the seller notifications (new order, low stock, requests). |
| `phone` | `string` | `''` | Settings | Seller's phone number. |
| `iban` | `string` | `''` | Settings | In groups of four, e.g. "DE89 3704 0044 0532 0130 00". |
| `bic` | `string` | `''` | Settings | BIC of the seller's bank account. |
| `bankBeneficiary` | `string` | `''` | Settings | Account holder name. |
| `invoiceFooter` | `string` | `''` | Settings | Free text printed at the bottom of invoices, e.g. the register entry. |
| `tradeRegisterText` | `string` | `''` | Settings | The trade register line printed on invoices: the register the business is entered in and its number there. |

### SellerForm

`IgniterShop\Settings\Config\SellerForm` · `.env`: `sellerform.<property>` · Registrar: `SellerForm()` · see [Seller settings](seller-settings.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `businessIdExamples` | `?string` | `null` | class | Where the placeholders of the business ids come from: a class implementing BusinessIdExamplesInterface, created without arguments. |


## Shipping

### Shipping

`IgniterShop\Shipping\Config\Shipping` · `.env`: `shipping.<property>` · Registrar: `Shipping()` · see [Shipping carriers](shipping-carriers.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `drivers` | `array` | `{"flat_rate":"IgniterShop\Shipping\Drivers\FlatRate","pickup":"IgniterShop\Shipping\Drivers\Pickup"}` | registry | Shipping drivers by code => class; `shipping_methods.driver` stores the code. Only these can be chosen in the admin or used at checkout; see [Shipping carriers](shipping-carriers.md). |
| `carriers` | `array` | `{"manual":"IgniterShop\Shipping\Drivers\ManualCarrier"}` | registry | Carriers by code (CarrierInterface::code()) => class. |
| `syncDays` | `int` | `60` |  | shipments:sync polls shipments created within this many days that have not reached a final status. |


## Shop

### About

`IgniterShop\Shop\Config\About` · `.env`: `about.<property>` · Registrar: `About()` · see [Home page](home-page.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `eyebrow` | `string` | `''` | Settings | Small line above the headline. |
| `title` | `string` | `''` | Settings | The big headline; $accent continues it in the accent colour. |
| `accent` | `string` | `''` | Settings | Words continuing the headline in the accent colour. |
| `text` | `string` | `''` | Settings | Paragraphs separated by an empty line, plain text. |
| `photo` | `string` | `''` | Settings | A picture under public/ beside the text, with its alt text. |
| `photoAlt` | `string` | `''` | Settings | Alt text of the photo. |
| `stepsTitle` | `string` | `''` | Settings | Title of the numbered steps (how a piece is made). |
| `steps` | `string` | `''` | Settings | The steps, one `title \| text` per line. |
| `signature` | `string` | `''` | Settings | Signs the letter (the text after its first paragraph), e.g. the names of the people behind the shop. |
| `stats` | `string` | `''` | Settings | Figures in a row, one `value \| label` per line. |
| `people` | `string` | `''` | Settings | People, one `name \| role \| phone \| photo path` per line. |
| `ctaTitle` | `string` | `''` | Settings | Title of the dark band with a button at the bottom. |
| `ctaText` | `string` | `''` | Settings | Text of the bottom band. |
| `ctaLabel` | `string` | `''` | Settings | Button label of the bottom band. |
| `ctaUrl` | `string` | `''` | Settings | Button URL of the bottom band. |
| `metaDescription` | `string` | `''` | Settings | Meta description of the page. |
| `hidden` | `array` | `[]` | Settings | Sections hidden from the page (Content › About us, "Show on the site"): keys of AboutSettings::FIELDS sections, e.g. `['facts']`. |

### Home

`IgniterShop\Shop\Config\Home` · `.env`: `home.<property>` · Registrar: `Home()` · see [Home page](home-page.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `heroEyebrow` | `string` | `''` | Settings | Small stamp above the hero title, e.g. where and since when. |
| `heroTitle` | `string` | `''` | Settings | Hero title. |
| `heroAccent` | `string` | `''` | Settings | Words after the title in the accent colour, e.g. the last word. |
| `heroText` | `string` | `''` | Settings | Text beside the title. |
| `heroPrimaryLabel` | `string` | `''` | Settings | Main button. Empty: "Do obchodu" (`Shop.home.shopNow`). |
| `heroPrimaryUrl` | `string` | `''` | Settings | URL of the main button. Empty: all products (the search page without a query). |
| `heroSecondaryLabel` | `string` | `''` | Settings | Second button. |
| `heroSecondaryUrl` | `string` | `''` | Settings | URL of the second button. |
| `heroSecondaryDefault` | `array` | `[]` |  | The second button while its label is empty: `['route' => …, 'label' => …]`, a named storefront route and the language key of its label, set by the package that owns the page. |
| `heroImage1` | `string` | `''` | Settings | First photo under the hero, a path under public/ (without one a placeholder shows the alt text). |
| `heroImage1Alt` | `string` | `''` | Settings | Alt text of the first photo. |
| `heroImage2` | `string` | `''` | Settings | Second photo under the hero, a path under public/. |
| `heroImage2Alt` | `string` | `''` | Settings | Alt text of the second photo. |
| `heroSlides` | `int` | `5` |  | The hero slideshow shows the newest products that have a photo (the same products as the home page row, so none only for businesses), at most this many. |
| `heroSlideSeconds` | `int` | `5` |  | Seconds each slide stays before the next one fades in. |
| `heroSticker` | `string` | `''` | Settings | Round sticker on the slideshow, e.g. a free shipping threshold. |
| `statValue` | `string` | `''` | Settings | Dark tile beside the photos: a big value ("3 days") and a sentence. |
| `statText` | `string` | `''` | Settings | Sentence of the dark tile. |
| `bandItems` | `string` | `''` | Settings | The running band under the hero, one item per line. |
| `featuredTitle` | `string` | `''` | Settings | Title of the newest products section. |
| `promo1Eyebrow` | `string` | `''` | Settings | Small line of the first promo tile (two promo tiles sit under the products). |
| `promo1Title` | `string` | `''` | Settings | Title of the first promo tile (empty hides the tile). |
| `promo1Text` | `string` | `''` | Settings | Text of the first promo tile. |
| `promo1Label` | `string` | `''` | Settings | Button label of the first promo tile. |
| `promo1Url` | `string` | `''` | Settings | Button URL of the first promo tile. |
| `promo2Eyebrow` | `string` | `''` | Settings | Small line of the second promo tile. |
| `promo2Title` | `string` | `''` | Settings | Title of the second promo tile (empty hides the tile). |
| `promo2Text` | `string` | `''` | Settings | Text of the second promo tile. |
| `promo2Label` | `string` | `''` | Settings | Button label of the second promo tile. |
| `promo2Url` | `string` | `''` | Settings | Button URL of the second promo tile. |
| `instagramUrl` | `string` | `''` | Settings | Instagram profile URL. |
| `instagramPosts` | `string` | `''` | Settings | Posts of the default feed (ManualInstagramFeed), one per line: `image path under public/ \| post URL`. |
| `instagramCount` | `int` | `6` |  | Tiles in the Instagram section. |
| `instagramFeed` | `string` | `"IgniterShop\Shop\Libraries\ManualInstagramFeed"` | class | Where the Instagram posts come from. |
| `hidden` | `array` | `[]` | Settings | Sections hidden from the page (Content › Home page, "Show on the site"): keys of HomeSettings::FIELDS sections, e.g. `['promo2']`. |

### Shop

`IgniterShop\Shop\Config\Shop` · `.env`: `shop.<property>` · Registrar: `Shop()` · see [Themes](themes.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `name` | `string` | `"My Shop"` | Settings | Name of the shop: storefront header, page metadata (og:site_name), home page title, e-mails, error pages, the admin and the product brand in feeds. |
| `description` | `string` | `''` | Settings | Meta description of the home page, set in Settings › Shop (default: `shop.description` in .env). |
| `logo` | `string` | `''` | Settings | Logo in the storefront header: a path under public/, e.g. `assets/brand/logo.svg` (`shop.logo` in .env). |
| `shareImage` | `string` | `''` | Settings | Default share picture: a path under public/ (JPEG or PNG, usually 1200 x 630; WebP works but some apps do not show it), set in Settings › Shop. It is the og:image of every storefront page without a picture of its own (home page, about page, search, pages, categories and products without an image). Empty: those pages send none. |
| `homeTitle` | `string` | `''` | Settings | Title of the home page (the browser tab and the search result), set in Settings › Shop; one value for all languages. Empty: the shop name alone. |
| `returnDays` | `int` | `14` | Settings | Days a customer may return goods, sent to search engines as the Organization's `hasMerchantReturnPolicy` (Settings › Shop). 0 announces no policy. Products flagged "made to measure" are announced as not returnable. Both need the seller's country (Settings › Seller). |
| `deliveryNote` | `string` | `''` | Settings | Shipping and returns in a sentence or two, shown under every product (Settings › Shop), e.g. delivery times, prices and the return period. |
| `logoWidth` | `int` | `160` |  | Intrinsic size of the logo in pixels, so the header does not jump while it loads. |
| `logoHeight` | `int` | `40` |  | Intrinsic height of the logo in pixels. |
| `sitemapProviders` | `array` | see class | registry | Classes that add URLs to sitemap.xml. |
| `sitemapCacheTtl` | `int` | `900` |  | Seconds sitemap.xml is cached for. |
| `ratingProviders` | `array` | `[]` | registry | Where product ratings come from (stars on cards and the product page, schema.org aggregateRating), added by a domain's Registrar the same way as sitemapProviders. |
| `newBadgeDays` | `int` | `30` |  | A product added within this many days gets the "New" sticker on its card, unless it has its own badge or is made to order. |
| `jsonLdReviews` | `int` | `5` |  | Published reviews put into the product's JSON-LD. |

### SiteImages

`IgniterShop\Shop\Config\SiteImages` · `.env`: `siteimages.<property>` · Registrar: `SiteImages()` · see [Home page](home-page.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `path` | `string` | `"media/site/"` |  | Folder under public/ the pictures are written to. |
| `maxBytes` | `int` | `8388608` |  | Largest accepted upload, in bytes. |
| `maxSide` | `int` | `8000` |  | Longest accepted side and most pixels of an upload; GD decodes the whole picture, so this bounds the memory it takes. |
| `maxPixels` | `int` | `40000000` |  | Most pixels accepted in an upload. |
| `quality` | `int` | `88` |  | Quality the pictures are written again with (JPEG and WebP). |
| `libraryLimit` | `int` | `60` |  | Pictures the "choose from uploaded" list shows, newest first. |


## Users

### Auth

`IgniterShop\Users\Config\Auth` · `.env`: `auth.<property>` · Registrar: `Auth()`

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `authenticators` | `array` | see class |  | Shield's authenticators, with a session authenticator that never remembers staff (a remembered device would skip their 2FA code) and that ends a user's other sessions when their password changes or a reset is forced. |
| `actions` | `array` | see class |  | Shield actions: e-mail activation after registration (`ExpiringEmailActivator`), an e-mailed code for every staff login. |
| `email2FALifetime` | `int` | `600` |  | Seconds an e-mailed login code is valid after it is sent. |
| `email2FAMaxAttempts` | `int` | `5` |  | Tries on one mailed code before it is discarded. Only a newly mailed code gives new tries. |
| `email2FAUserMaxAttempts` | `int` | `15` |  | Tries a staff member has in all, across codes, before the pending login ends and the password is asked again. |
| `email2FAUserAttemptsWindow` | `int` | `3600` |  | Seconds after the last wrong code that the count above starts over; a right code starts it over at once. |
| `email2FAMailCooldown` | `int` | `60` |  | Seconds after a login code is mailed to a staff member before another one is sent. Counted per user, apart from `authMailCooldown`. |
| `email2FAMailDailyLimit` | `int` | `20` |  | Login codes mailed to one staff member a day at most. |
| `emailActivateLifetime` | `int` | `1800` |  | Seconds an account activation code is valid after it is created. |
| `emailActivateMaxAttempts` | `int` | `5` |  | Wrong activation codes allowed before the code is discarded. Counted per user; only a newly mailed code gives new tries. |
| `authMailCooldown` | `int` | `120` |  | Seconds after a login link is mailed to an address before another one is sent to it. Requests in between get the same answer but no mail. |
| `authMailDailyLimit` | `int` | `10` |  | Login links mailed to one address a day at most. |
| `activationMailCooldown` | `int` | `120` |  | Seconds after an account activation code is mailed to an address before another one is sent to it; counted apart from login links. |
| `activationMailDailyLimit` | `int` | `10` |  | Account activation codes mailed to one address a day at most. |
| `inactiveAccountDays` | `?int` | `7` |  | Days an account that was never activated is kept after registering; `users:prune-inactive` (daily, in the platform's schedule) deletes older ones, which frees their e-mail. Staff accounts and accounts with orders are kept. Null or 0 turns it off. Until then, such an address cannot be invited as staff. |
| `staffInviteLifetime` | `int` | `259200` |  | Seconds the link in a staff invite e-mail is valid. |
| `mailQueue` | `string` | `"emails"` |  | Queue the staff invite e-mails are pushed to. |
| `views` | `array` | see class |  | Storefront-styled views. |
| `redirects` | `array` | see class |  | Customers land on their account after signing in; staff go to the admin (see loginRedirect()). |
| `minimumPasswordLength` | `int` | `10` |  | Shortest accepted password. |
| `passwordValidators` | `array` | see class |  | PwnedValidator checks the password against Have I Been Pwned using k-anonymity: only the first five characters of its SHA-1 hash leave the server. |
| `userProvider` | `string` | `"IgniterShop\Users\Models\UserModel"` |  | The user model Shield uses (the platform's `UserModel`). |

The staff login code counters are kept in the table `auth_staff_2fa`, not in the cache. When a staff member's tries in all are used up, the audit log shows `user.twoFactorLocked` with the IP address. The lock clears by itself about `email2FAUserAttemptsWindow` seconds (an hour) after the last wrong code; changing the password (or forcing a reset) stops further tries with the old one. To clear it at once, delete the user's row from `auth_staff_2fa`.

### AuthGroups

`IgniterShop\Users\Config\AuthGroups` · `.env`: `authgroups.<property>` · Registrar: `AuthGroups()`

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `defaultGroup` | `string` | `"customer"` |  | Everyone who registers in the shop is a customer. |
| `groups` | `array` | see class |  | Shield groups: `superadmin`, `admin`, `customer`. |
| `permissions` | `array` | see class |  | Permissions the routes check (`admin.access`, `<domain>.manage`, `audit.view`, ...). |
| `matrix` | `array` | see class |  | Which group holds which permissions. |


## Wishlist

### Wishlist

`IgniterShop\Wishlist\Config\Wishlist` · `.env`: `wishlist.<property>` · Registrar: `Wishlist()` · see [Wishlist](wishlist.md)

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `guestsEnabled` | `bool` | `true` | Settings | Whether visitors without an account can keep a wishlist (in a cookie). |
| `maxItems` | `int` | `100` | Settings | Products one list may hold. |
| `cookieName` | `string` | `"wishlist"` |  | Name of the cookie holding a guest list's public id (ULID). |
| `lifetimeDays` | `int` | `180` |  | Days an untouched guest list is kept: the lifetime of the cookie and the age `wishlist:prune` deletes at. |
| `changes` | `int` | `30` |  | Wishlist changes a visitor may make per window, counted per IP address and per session. |
| `changeSeconds` | `int` | `60` |  | The window of $changes, in seconds. |
| `adminPerPage` | `int` | `25` |  | Products per page of the admin ranking. |
| `periods` | `array` | `[30,90,365,0]` |  | Periods (days) offered by the admin ranking; 0 is "all time". |
| `couponPrefix` | `string` | `"FAV"` |  | Prefix of the coupon codes generated for offers. |
| `mailQueue` | `string` | `"emails"` |  | Queue of the offer e-mails. |
| `productSummaryProvider` | `?string` | `null` | class | What the list page shows of each product (name, link, photo, price). |


## Country packs

A country pack adds config classes of its own and documents them with the pack. The Slovak pack's (`IgniterShop\Slovakia\Config\EInvoicing` and `IgniterShop\Slovakia\Config\Kros`) are listed in its documentation (`docs/configuration.md` in `ignitershop/country-sk`); see [Country packs](country-packs.md).


## Meilisearch add-on

### Meilisearch

`IgniterShop\Meilisearch\Config\Meilisearch` · `.env`: `meilisearch.<property>` · Registrar: `Meilisearch()` · see [Meilisearch](meilisearch.md). Its Registrar also sets `Search::$engine` and `Search::$host` (`http://127.0.0.1:7700`).

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `typoOneTypoMinChars` | `int` | `5` |  | Shortest query word that allows one typo. |
| `typoTwoTyposMinChars` | `int` | `9` |  | Shortest query word that allows two typos. |
| `maxValuesPerFacet` | `int` | `300` |  | Values Meilisearch counts per facet. |
| `maxTotalHits` | `int` | `5000` |  | Hits a search can page through. |


## Comgate add-on

### Comgate add-on

`IgniterShop\Comgate\Config\Comgate` · `.env`: `comgate.<property>` · Registrar: `Comgate()` · the add-on `ignitershop/comgate`, see [Add-ons](add-ons.md) and its README

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `merchant` | `string` | `''` |  | The e-shop connection id from the Comgate client portal. |
| `secret` | `string` | `''` |  | The connection's password from the portal. |
| `test` | `bool` | `false` |  | Test mode: payments are created as test payments, and only test payments are accepted. |
| `apiBaseUrl` | `string` | `"https://payments.comgate.cz/v2.0"` |  | Base URL of the Comgate REST API. |
| `currency` | `string` | `''` |  | ISO 4217 currency of the payments; the shop's prices are in it. |
| `country` | `string` | `''` |  | Country whose methods the gateway offers (ISO 3166-1 alpha-2 or ALL). |
| `methods` | `string` | `"CARD_ALL+APPLEPAY_REDIRECT+GOOGLEPAY_REDIRECT+BANK_ONLY"` |  | Methods offered on the gateway page: a Comgate selection expression (`+` adds, `-` removes). |
| `allowedIps` | `string` | `"89.185.236.55/32"` |  | Addresses push notifications may come from (CIDR). |
| `expirationMinutes` | `int` | `60` |  | Minutes the payer has to finish a payment (30 to 10080). |
| `connectTimeout` | `int` | `5` |  | Seconds to wait for a connection to the API. |
| `timeout` | `int` | `20` |  | Seconds to wait for an API answer. |


## Packeta add-on

### Packeta add-on

`IgniterShop\Packeta\Config\Packeta` · `.env`: `packeta.<property>` · Registrar: `Packeta()` · the add-on `ignitershop/packeta`, see [Add-ons](add-ons.md) and its README

| Property | Type | Default | Kind | Meaning |
|---|---|---|---|---|
| `apiKey` | `string` | `''` |  | Packeta API key (client section). Keep it in `.env`. |
| `apiPassword` | `string` | `''` |  | Packeta API password (client section). Keep it in `.env`. |
| `senderLabel` | `string` | `''` |  | Sender label ("Označenie odosielateľa", the `eshop` attribute of a packet), as set up in the client section. |
| `apiUrl` | `string` | `"https://www.zasilkovna.cz/api/rest"` |  | Base URL of the Packeta REST API. |
| `validateUrl` | `string` | `"https://widget.packeta.com/v6/pps/api/widget/v1/validate"` |  | Pickup point validation endpoint. |
| `widgetUrl` | `string` | `"https://widget.packeta.com/v6/www/js/library.js"` |  | The widget library, loaded by the checkout script (packeta-picker.js) only when the customer opens the picker. |
| `verifyPoints` | `bool` | `true` |  | Check every chosen point with Packeta's validation endpoint (needs apiKey). |
| `labelFormat` | `string` | `"A6 on A6"` |  | Label format of packetLabelPdf: "A6 on A6", "A6 on A4", "A7 on A7", "A7 on A4", "105x35mm on A4", "A8 on A8". |
| `homeCarrierId` | `int` | `0` |  | Home delivery carrier (`addressId` of a home delivery packet), from the carrier feed: https://pickup-point.api.packeta.com/v5/{apiKey}/carrier/json?lang=en. |
| `defaultWeightGrams` | `int` | `1000` |  | Weight of one piece in grams when the variant has none (`weight_g` 0); a method may set its own in `config.default_weight_g`. |
| `cashOnDeliveryMethods` | `array` | `["cash_on_delivery"]` |  | Payment methods whose amount Packeta collects (packet `cod`). |
| `trackingUrl` | `string` | `"https://tracking.packeta.com/{locale}/?id={id}"` |  | Public tracking link; {locale} is the order's language, {id} the packet id. |
| `timeout` | `int` | `20` |  | Seconds to wait for an API answer. |
| `connectTimeout` | `int` | `5` |  | Seconds to wait for a connection to the API. |
| `appIdentity` | `string` | `''` |  | Sent to the widget as `appIdentity` (name and version of the integration); left out when empty. |
| `currency` | `string` | `''` |  | Currency of `cod` and `value` in createPacket (ISO 4217). |
| `defaultCountries` | `array` | `[]` |  | Countries (ISO 3166-1 alpha-2) the pickup point widget offers when the shipping method has no country list of its own. |
