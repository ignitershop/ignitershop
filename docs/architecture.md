# Architecture

A shop built on IgniterShop has three layers. Everything generic lives in the package; an installation holds only what makes it a particular shop.

```
┌────────────────────────────────────────────────────────────┐
│ Installation (a CodeIgniter app, your shop)                 │
│   app/Config: starter files, Registrar (locale, timezone),  │
│   Layouts, Tasks                                            │
│   resources/css/theme.css: colours, fonts, texture          │
│   brand files, .env, Docker and deploy, installation tests  │
├────────────────────────────────────────────────────────────┤
│ IgniterShop domains  (IgniterShop\<Name>)                   │
│   Catalog, Cart, Checkout, Orders, Invoices, Payments, …    │
├────────────────────────────────────────────────────────────┤
│ IgniterShop core  (IgniterShop\Core)                        │
│   Registrar, filters, CSP, BaseController, layouts, errors, │
│   bundles, publishers, helpers, app:init, schedule          │
├────────────────────────────────────────────────────────────┤
│ CodeIgniter 4, Shield, Settings, Queue, Tasks, htmx,        │
│ Alpine.js, Tailwind CSS, Tabler                             │
└────────────────────────────────────────────────────────────┘
```

## The rule

- **Generic goes into the package.** A feature, a fix or a setting that another shop could use belongs in a domain or the core. No brand, seller, domain or e-mail address in package code: those come from Settings or `.env`.
- **Specific stays in the installation.** Its locale and timezone, its theme, logos and fonts, its own pages or integrations nobody else needs, its deployment.
- **Configurable, not hardcoded.** Thresholds and texts live in domain config (`Config/<Name>.php`, overridable through `.env` or a Registrar) or in Settings.
- **Extension points over special cases.** Variable behaviour sits behind an interface with a default implementation registered in config (payment and shipping drivers, search providers, meta suggesters), so an installation swaps or adds one without forking.
- **Country-specific code stays separable.** What belongs to one country (VAT rates, national payment QR codes, business identifier formats, holidays, accounting integrations) sits behind generic interfaces, implemented by a [country pack](country-packs.md); the Slovak pack is the reference.

## Core

`IgniterShop\Core` (`src/Core/`) is the wiring every shop needs.

| Piece | Class or path | Notes |
|---|---|---|
| Config overrides | `Config\Registrar` | Security (CSRF, honeypot, secure cookies), global and path filters, a strict Content-Security-Policy, database sessions, mail defaults, error view path. Discovered by CodeIgniter like any registrar. |
| CSP origins | `Config\ContentSecurity`, `Contracts\ContentSecurityPolicyProviderInterface` | Third-party origins domains add to the policy (carriers' pickup point pickers, measuring tools). See [Extending the layouts](layout-extensions.md). |
| CSRF exemptions | `Config\CsrfExempt` | Paths the global CSRF filter skips: probes, feeds, file downloads, webhooks. A domain or package adds its webhook from its Registrar (`CsrfExempt()`: `paths`) and verifies the caller itself. |
| Private pages | `Config\PrivatePaths` | First path segments of pages search engines should not index or crawl. The `noindex` filter sends `X-Robots-Tag: noindex, nofollow` for them (a page that sets the header itself keeps it) and robots.txt disallows only `$disallow` (the admin by default), so a crawler can still read the header. A domain or package adds its own from its Registrar (`PrivatePaths()`: `paths`). |
| Install data | `Config\Install` | Seeders `app:init` runs on every install: a tax class, payment and shipping methods, legal page drafts, all neutral. A country pack replaces some, an installation appends its own. See [Base data of a new shop](install-data.md). |
| Base controller | `Controllers\BaseController` | The installation keeps an empty `App\Controllers\BaseController` that extends it, because Shield's controllers extend `App\Controllers\BaseController` by convention. |
| Health check | `Controllers\HealthController`, route `health` | JSON for container probes, no session. Only a caller on a loopback address gets the database state; anyone else gets a bare `ok` without a database query. |
| Filters | `Filters\BoostBoundary`, `PermissionsPolicy`, `PostFormHoneypot`, `ForcePasswordReset`, `AuthThrottle`, `SameOriginRequest` (`same-origin`) | See the class docblocks. `auth-throttle` is Shield's `auth-rates` (10 requests a minute on the sign-in pages) counted per client like the platform's other throttles. |
| Rate limit keys | `Libraries\ClientAddress` | Every throttle counts a client by its IPv4 address or its IPv6 /64 network, so rotating IPv6 addresses does not reset a limit. A domain or package that adds a throttle keys it with `ClientAddress::key()`. |
| Layouts and error pages | `Views\Layouts\shop`, `Views\errors`, `Config\BaseLayouts` | The installation's `Config\Layouts` extends `BaseLayouts`, which names the shop layout and the Admin domain's (`IgniterShop\Admin\Views\Layouts\admin`). |
| Shop layout extensions | `Config\ShopLayout`, `Contracts\ShopScriptProviderInterface` | View cells domains add to the head and the end of the body, and scripts after the platform's own (the consent banner, pickup point pickers). See [Extending the layouts](layout-extensions.md). |
| Front end | `Bundles\*`, `Publishers\*` | Bundles per layout (`FrontendBundle` is their base); publishers copy vendor libraries and the platform's own scripts and styles to `public/assets`. |
| Helpers | `helpers.php`; `Helpers\icon_helper`, `money_helper`, `dev_helper`, `format_helper` | Composer loads `src/Core/helpers.php` with the autoloader (`autoload.files`): `icon`, `money` and `dev`, plus Shield's `auth` and Settings' `setting`. They exist in web requests, spark commands and tests without the installation listing them. `format` is loaded by name where it is used. |
| Development shortcuts | `Config\Dev` | `host` (`shop.test`): dev users and one-click sign-in only work in the development environment on that host, and in a web request only for a client on a loopback address that asks for that host. `users`: the dev users and their groups. |
| Commands | `Commands\InitApp` (`app:init`) | Publish, `migrate --all`, seed the base data, clear the cache. Safe on every deploy. |
| Schedule | `Libraries\Schedule`, `Config\BaseTasks` | The platform's cron jobs; the installation's `Config\Tasks` extends `BaseTasks`, which registers them. |

## Domains

The package is split by domains. Each one is self-contained under `src/<Name>/` with the namespace `IgniterShop\<Name>`, next to the core in `src/Core/`. Every domain is always on; there is nothing to install, enable or disable.

```
src/<Name>/
  Config/Routes.php           routes of the domain
  Config/Registrar.php        optional: filter aliases, admin menu entries, validation rules
  Config/<Name>.php           optional: domain settings (BaseConfig, .env-overridable)
  Controllers/  Entities/  Models/  Services/  Libraries/
  Database/Migrations/  Database/Seeds/
  Language/{sk,en}/<Name>.php
  Views/Shop/  Views/Admin/
```

### Folders inside a domain

Every domain uses the same folders, and only those it needs. A class goes where its kind is, never into a folder of its own feature; there are no sub-folders in `Libraries/`, `Services/`, `Data/` or `Contracts/`.

| Folder | Holds |
|---|---|
| `Config/` | `Routes.php`, `Registrar.php`, `Events.php`, `Services.php` and the domain's config classes |
| `Controllers/` | controllers; `Controllers/Admin/` for the admin |
| `Cells/`, `Filters/`, `Commands/`, `Helpers/`, `Validation/`, `Language/`, `Views/` | as in CodeIgniter: view cells, request filters, spark commands, helper files, validation rule classes, language files, views (`Views/Shop/`, `Views/Admin/`, `Views/Email/`) |
| `Database/` | `Migrations/` and `Seeds/` |
| `Entities/`, `Models/` | CodeIgniter entities and models, one model per table |
| `Contracts/` | every public interface of the domain: the extension points an installation, a country pack or another domain implements. Named `…Interface`. All of them are indexed in [Extension points](extension-points.md). |
| `Drivers/` | the interchangeable implementations of the domain's own contract that a shop picks from a list in config: payment and shipping drivers, carriers, feed formats, mail providers |
| `Services/` | classes that act: write to the database or the settings, run a use case, hold a transaction |
| `Libraries/` | everything else that is code: calculators, formatters, readers, mailers, link builders, default implementations of a single contract (`Config\…::$<name>` names one class), and a domain's implementations of another domain's contract (search providers, sitemap providers, translation coverage, indexers) |
| `Data/` | read-only value objects passed between services and domains, including the types a contract takes and returns |
| `ViewModels/` | read-only objects built for a view: a page, a card, a price tag |
| `Enums/`, `Exceptions/`, `Jobs/` | enums, the domain's exceptions, queue jobs |

The core adds `Bundles/` and `Publishers/` for the front end. CodeIgniter instantiates every class it finds in a `Publishers/` folder, so the abstract `FrontendPublisher` the publishers extend lives in `Core\Libraries`. A folder outside this list is a reason to look twice; the one exception is `Users/Authentication/`, which mirrors Shield's own namespace for the authenticator and the login action it overrides.

- A domain's Registrar only adds aliases and its own config; it never returns `globals` for Filters, which belong to the core.
- Admin routes are grouped under `admin/…` with a `permission:<domain>.manage` filter; the core applies the session and `admin.access` to every `admin*` path.
- A domain may use another domain's public services and models and reference its tables, as far as the dependency rules below allow. Migrations of every namespace run together (`migrate --all`), ordered by their timestamps, so a migration only has to be dated after the migrations that create the tables it references (and never in the future; a test checks that).
- Domain namespaces come from Composer: the package's `composer.json` has a PSR-4 entry for every domain (`"IgniterShop\\Catalog\\": "src/Catalog/"`), and CodeIgniter discovers Composer namespaces (routes, registrars, events, commands, language files, migrations). Discovery works per registered namespace, so the entries stay one per domain rather than a single `IgniterShop\\` root. An installation's `Config\Autoload` stays the framework's starter. A new domain needs its PSR-4 line in `composer.json`.
- Namespaces are discovered in Composer's order, not alphabetically or by dependency. A list that several domains' Registrars append to must not depend on that order: give its entries an explicit `order`, as the admin menu does.

## Public and internal code

What an installation, a country pack or an add-on may use, implement and extend is the [public API](public-api.md): contracts, value objects, enums, exceptions, configs, entities and models, drivers, controllers, the implementations registered in config, the test support and a short list of services. Everything else is marked `@internal` and is `final`; it may change in any release.

Controllers are open for extension, as in Shield: to change a page, an installation extends its controller and points the route at the subclass in its `app/Config/Routes.php`, whose routes win over the domains' ([Overriding a controller](public-api.md#overriding-a-controller)). The public actions, protected methods, route names and URLs are the promise; private methods and the data handed to views are not. PHPStan reports an installation's use of internal classes, and every add-on checks itself with `IgniterShop\Testing\PublicApi`.

## Dependencies between domains

Which domain may use which is written down in `deptrac.yaml` at the package root and checked by [deptrac](https://github.com/deptrac/deptrac) in CI (the IgniterShop QA workflow). Every domain is a layer collected by its folder, so classes, views and `Config/Events.php` all count. Two small parts are public to every domain: **AdminContracts** (`Admin\Contracts`, `Admin\Data`, `Admin\Libraries\SearchTerm`: admin search, dashboard notice and dashboard stats providers) and **ShopContracts** (`ProductRatingProviderInterface`, `ProductRating`, `ProductSummaryProviderInterface`, `ProductSummary`, `ImageView`, `SitemapProviderInterface`, `SitemapEntry`). Everyone may use Core.

| Domain | May depend on (besides Core) |
|---|---|
| Core | nothing |
| Users, Settings, Search, Mail, Consent | nothing |
| Languages | AdminContracts |
| Audit | Users |
| Media | Audit |
| Admin | AdminContracts |
| Tax | AdminContracts, Audit, Languages, Settings |
| Catalog | AdminContracts, Audit, Languages, Media, Search, Tax |
| Shipping | Audit, Catalog, Languages |
| Payments | Audit, Catalog, Languages, Shipping |
| Customers | AdminContracts, Users |
| Cart | AdminContracts, ShopContracts, Catalog, Payments, Settings, Shipping, Tax |
| Orders | AdminContracts, Audit, Cart, Catalog, Customers, Payments, Settings, Shipping |
| Invoices | AdminContracts, Cart, Mail, Orders, Payments, Settings, Tax |
| Returns | AdminContracts, Catalog, Orders, Payments, Settings |
| Discounts | AdminContracts, Audit, Cart, Catalog, Languages, Orders |
| Checkout | Cart, Customers, Orders, Pages, Payments, Settings, Shipping |
| Shop | ShopContracts, Cart, Catalog, Media, Reviews, Search, Settings, Tax, Wishlist |
| Reviews | ShopContracts, Catalog, Customers, Orders |
| Wishlist | ShopContracts, Catalog, Customers, Discounts |
| Pages | ShopContracts, Audit, Catalog, Languages, Settings, Shop |
| Feeds | Catalog, Shop |
| Inquiries | AdminContracts, ShopContracts, Cart, Catalog, Customers, Orders, Pages, Returns, Settings, Shop, Tax |
| Account | Checkout, Customers, Orders, Returns, Reviews, Users |

The graph has no cycles, and no code breaks it any more: `deptrac.baseline.yaml` is empty.

How the removed edges were inverted, as examples for new code:

- **Core → Consent, Shipping**: Core asks the providers registered in `ContentSecurity` and `ShopLayout` for CSP origins, view cells and scripts ([Extending the layouts](layout-extensions.md)); the admin layout moved into the Admin domain.
- **Cart → Shop, Wishlist → Shop**: the cart and the wishlist read products through `ProductSummaryProviderInterface` (ShopContracts), which Shop registers in `Cart::$productSummaryProvider` and `Wishlist::$productSummaryProvider`.
- **Admin → Orders**: the dashboard draws what `DashboardStatsProviderInterface` (AdminContracts) returns; Orders registers its `DashboardStats` in `Dashboard::$statsProvider`.
- **Orders → Invoices, Returns; Catalog → Wishlist; Customers → Orders, Invoices, Returns, Account**: the order detail, the product edit and the customer detail render [page slots](slots.md); the other domain registers a cell for the slot (invoices and returns on the order, the wishlist count on the product, orders, invoices, returns and the GDPR buttons on the customer). The customer list takes its order columns from a `CustomerListColumnsInterface` provider, and the admin GDPR export and erasure of a customer are Account's routes.
- **Audit → Orders**: Orders writes its own audit entries (listeners in `Orders/Config/Events.php`), since Orders may use Audit.
- **Settings → Customers**: the seller form asks `BusinessIdExamplesInterface` (Core) for the business id placeholders; Customers registers its implementation in `SellerForm::$businessIdExamples`.

The baseline stays empty. A new dependency between domains is a decision: add it to the ruleset in `deptrac.yaml` (and to the table above), never to the baseline; a use against the graph is inverted with a provider, a slot or an event instead.

Deptrac only sees PHP references. It does not see class names in strings (seeders in `Config\Install`, `view_cell('…')` calls) or queries on another domain's tables; those are not checked yet.

Run it locally with `composer deptrac` (in the package, or at the root of an installation that develops the package).

## Languages and URLs

- The shop's **default language has no URL prefix** (`/p/slug`); every other language it runs in lives under its code (`/en/p/slug`). Which languages exist is the installation's choice: `App::$defaultLocale` and `App::$supportedLocales` in its Registrar; which of them are live is Settings › Languages. A shop in one language has no prefixes and no switcher; an English shop has English at `/` and, say, Slovak at `/sk/`.
- `IgniterShop\Core\Libraries\ShopLocales` answers which languages are prefixed and switched on. `LocalisedRoutes::add()` registers a domain's storefront routes once for the default language and again under each prefix (route names `en:<name>`); webhooks, feeds, files, the sitemap and the admin stay unprefixed.
- The global `url-locale` filter sets the request's language from the prefix and answers 404 for a language that is not switched on.
- `route_to()` and `url_to()` follow the page's language: the package replaces `route_to()` in `src/Core/Common.php`, which the installation's `app/Common.php` requires, so views keep naming the plain route. It has to be there: the framework loads `app/Common.php` before its own functions and before Composer's autoloader, so nothing in a package can define `route_to()` first.
- Path filters that guard storefront paths are registered with their prefixed variants too (`account*` and `en/account*`).
- Every page with a slug works out its URL in each language (`LocaleUrls::alternates()`): hreflang links, the sitemap and the language switcher in the header use them. Other pages switch language by swapping the prefix.

## Front end

- **No Node.** The package ships the browser libraries it uses in `resources/libraries` (htmx, Alpine.js, Tabler, Inter and the Tabler Icons the platform names), taken from the npm tarballs with a checksum by the maintainer script `bin/update-vendor-assets`; an installation needs no extra Composer repository. Its own extras (the full Tabler Icons set, theme fonts) are Composer `package` repositories in its root `composer.json`. Tailwind is the standalone CLI, `vendor/bin/tailwind` (pinned and checksum-verified).
- **Publishers** copy them to `public/assets/vendor`. `IgniterShopAssetsPublisher` copies the platform's own scripts and styles, and the IgniterShop logo and favicons (`assets/brand/ignitershop`), from the package's `public/assets` to the installation's `public/assets`. `InterFontPublisher` copies Inter, the typeface of the admin and the default storefront theme, to `public/assets/vendor/fonts/inter`. While the installation has no `public/assets/css/shop.css` of its own, `IgniterShopAssetsPublisher` puts the package's prebuilt neutral storefront CSS (`resources/dist/shop.css`, built from `resources/css/fallback.css` by `composer css:fallback` in the package) there. `TablerIconsPublisher` copies the full Tabler Icons set when the installation requires `npm-asset/tabler-icons`, the bundled subset otherwise. `composer assets` runs `spark publish` and builds the storefront CSS.
- **Bundles** (Tatter Assets) decide which files each layout loads: `ShopBundle` (Tailwind) or `AdminBundle` (Tabler).
- **htmx everywhere it makes sense.** Both layouts boost links and forms; in-page interactions use `hx-get` / `hx-post` with a target and controllers answer partials to htmx requests. `BoostBoundary` turns a boosted request into a full page load where the layout changes or the answer is not HTML.
- **Alpine CSP build.** No inline JavaScript expressions beyond property access and method calls; logic lives in `Alpine.data()` components in bundle files. No `<script>` blocks or inline handlers in views.
- **Storefront look.** `resources/css/storefront.css` holds neutral design tokens, base styles and components. The installation's Tailwind entry imports it and then its own theme. See [Themes](themes.md).

## Security

- CSRF, honeypot, invalid characters and secure headers run globally. Webhooks that cannot send a token get an `except` entry and verify the provider's signature instead.
- A strict CSP: everything from the shop's origin, no inline scripts or styles (in development only, `style-src-attr` allows `'unsafe-inline'` for the debug toolbar). Carriers and measuring tools add their origins through providers registered in `ContentSecurity` ([Extending the layouts](layout-extensions.md)).
- All input is validated on the server; models declare `$allowedFields`; output is escaped with `esc()`; queries use bindings.
- Public identifiers (orders, carts, links in e-mails) are ULIDs or signed URLs, never auto-increment ids. Signed URLs are checked with `IgniterShop\Core\Libraries\SignedUrls::verify()`, which refuses a link naming any HMAC algorithm other than `SignedUrl::$algorithm` (the library itself would take the one in the query string).
- State changes are POSTs. A GET with a side effect that must not be started from another site (a download that is recorded or audited) gets the `same-origin` route filter, which refuses requests whose `Sec-Fetch-Site` is `cross-site` or `same-site`.
- Money is integer cents, never a float.

## Data that is not code

- **Settings** (shop name, logo, seller details, menu, home page texts) live in the database and are edited in the admin.
- **Catalogue** moves between shops with `catalog:export` and `catalog:import` ([Catalog import and export](catalog-import.md)).
- **Base data** comes from the seeders in `Config\Install`, see [Base data of a new shop](install-data.md).

## Tests

The package's tests run on their own: `composer install` and `composer test` in the package. `src/Testing/bootstrap.php` builds a throwaway application in `build/testapp` (the framework's starter `app/` with the overrides from `src/Testing/app`), publishes the front-end assets into it and starts the framework's test bootstrap. The test database is MariaDB or MySQL, set in a `.env` in the package root (copy `.env.example`); while the package is developed inside an installation without its own `.env`, the installation's `.env` is used. An installation can also run them next to its own: its `phpunit.xml` has an `ignitershop` suite for the package's `tests` (with `TESTPATH` pointing there) and an `installation` suite. Database tests extend `IgniterShop\Testing\DatabaseTestCase`: the schema is built once per run and each test runs in a transaction that is rolled back. The bootstrap, these test cases and the fixtures are public in `IgniterShop\Testing` (`src/Testing`), so add-ons and country packs run their own tests the same way; see [Testing a pack or an add-on](country-packs.md#testing-a-pack-or-an-add-on).
