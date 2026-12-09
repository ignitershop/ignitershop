# Building a shop

A shop is a CodeIgniter 4 application (the *installation*) that requires IgniterShop and adds its own config, theme and brand. This page walks through a new one.

!!! tip "Start from the skeleton"
    `composer create-project ignitershop/skeleton myshop` gives you a shop with steps 1 to 4 done: the application, its config, `.env` with an encryption key, the Tailwind entry and an empty theme. See [Quick start](quick-start.md). This page explains what the skeleton contains, for a shop started from the CodeIgniter app starter or an existing application.

## Requirements

PHP 8.4 or newer with the extensions `ctype`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `mysqli`, `openssl` and `xmlwriter`; MariaDB 10.6 or newer, or MySQL 8.0.21 or newer (tested on MariaDB 11.4 and MySQL 8.4; PostgreSQL, SQLite and SQL Server are not supported). See [Requirements](requirements.md).

## 1. The application

Start from the CodeIgniter 4 app starter and require the package:

```bash
composer require ignitershop/ignitershop
```

While IgniterShop is not on Packagist, require it from its Git repository (a VCS repository), or from a local checkout through a path repository while you work on the platform itself:

```json
"repositories": {
    "ignitershop": {"type": "vcs", "url": "<the IgniterShop repository URL>"}
},
"require": {"ignitershop/ignitershop": "dev-develop"},
"minimum-stability": "dev",
"prefer-stable": true
```

```json
"repositories": {
    "ignitershop": {"type": "path", "url": "../ignitershop", "options": {"symlink": true}}
},
"require": {"ignitershop/ignitershop": "@dev"}
```

No other repository is needed: the package ships the browser files it uses (htmx, Alpine.js CSP and sort, Tabler, the Inter font and the Tabler Icons the platform names, in `resources/libraries`), and `php spark publish` copies them to `public/assets/vendor`.

### The full Tabler Icons set (optional)

`icon('name')` inlines a Tabler icon (outline). The package ships only the icons the platform itself uses, about 220 of the 5,500; any other name renders nothing. A shop whose own views or theme name other icons requires the full set, from a Composer `package` repository in its root `composer.json` (Composer reads those only from the root), with the version IgniterShop ships (`resources/libraries/README.md`):

```json
"repositories": {
    "npm-tabler-icons": {
        "type": "package",
        "package": {
            "name": "npm-asset/tabler-icons",
            "type": "npm-asset",
            "version": "3.52.0",
            "dist": {
                "type": "tar",
                "url": "https://registry.npmjs.org/@tabler/icons/-/icons-3.52.0.tgz",
                "shasum": "3e8656c1c96f6f035e1258d69d44919a458bda29"
            }
        }
    }
},
"require": {"npm-asset/tabler-icons": "3.52.0"}
```

`php spark publish` then copies the full set instead of the bundled icons.

## 2. Config

Leave the starter files in `app/Config` as they are (`Autoload.php`, `Constants.php`, `Routing.php`, `Filters.php`, … included); add or change only these:

| File | What it says |
|---|---|
| `Routes.php` | Remove the starter's `$routes->get('/', 'Home::index')`: the storefront, `/` included, comes from the Shop domain. The shop's own routes go here |
| `Layouts.php` | `class Layouts extends \IgniterShop\Core\Config\BaseLayouts {}`: the `shop` and `admin` layouts of the platform |
| `Tasks.php` | `class Tasks extends \IgniterShop\Core\Config\BaseTasks {}`: the platform's jobs; the shop's own go into `init()` after `parent::init($schedule)` |
| `Registrar.php` | The shop's own overrides only: `defaultLocale` (the language without a URL prefix), `supportedLocales` (the others, under `/<code>/` once switched on in Settings › Languages), `appTimezone`, extra install seeders (the methods of the carrier and gateway domains the shop uses, see [Base data of a new shop](install-data.md)), the local development host (`Dev()`: `host`) |

Require the package's replacements of framework functions at the end of `app/Common.php`, so links follow the page's language:

```php
require_once ROOTPATH . 'vendor/ignitershop/ignitershop/src/Core/Common.php';
```

Add `app/Controllers/BaseController.php` as an empty class extending `IgniterShop\Core\Controllers\BaseController`; Shield's login and registration controllers extend `App\Controllers\BaseController`.

**Do not run `php spark shield:setup`.** The platform already configures Shield: its `Auth` and `AuthGroups` configs are `IgniterShop\Users\Config\Auth` and `AuthGroups`, and its routes, helpers and migrations come with the package. The command would write `app/Config/Auth.php` and `AuthGroups.php`, and CodeIgniter prefers `Config\Auth` in `app/Config` over a package's, so they would silently shadow the platform's (views, redirects, roles and permissions). If you ran it, delete those files.

Everything else comes with the package:

- security, filters, CSP, sessions, mail and error pages from `IgniterShop\Core\Config\Registrar`;
- the domain namespaces from Composer (the package's PSR-4 entries, which CodeIgniter discovers; keep `Config\Modules::$discoverInComposer` on and leave `$composerPackages` empty, or include `ignitershop/ignitershop` in its `only` list);
- the helpers the platform uses everywhere (`auth`, `setting`, `dev`, `icon`, `money`), which Composer loads with the autoloader, so `Autoload::$helpers` needs none of them.

For local development, the sign-in page offers one-click login as seeded dev users, only when `CI_ENVIRONMENT` is `development` and `app.baseURL` is on the development host: `dev.host` in `.env` or `Dev()` in the Registrar (default `shop.test`; empty switches it off). The browser must also run on the same machine (a loopback address) and ask for that host, so a development install reachable from the network does not offer it.

## 3. `.env`

At least the base URL, the database, the encryption key and the shop's identity:

```ini
CI_ENVIRONMENT = production
app.baseURL = 'https://shop.example/'
app.allowedHostnames = 'shop.example'
encryption.key = hex2bin:…
database.default.hostname = …
database.default.database = …
shop.name = 'Example Shop'
currency.code = EUR          # ISO 4217; set before the first order
shop.logo = 'assets/brand/logo.svg'
email.fromEmail = 'shop@shop.example'
```

Production must send e-mail through a real server: set `email.protocol`, `email.SMTPHost`, `email.SMTPPort`, `email.SMTPUser`, `email.SMTPPass` and `email.SMTPCrypto`, or pick a provider in Settings › E-mail. The platform's SMTP default (a mail catcher on `localhost:2525`) applies only in development; see [Mail](mail.md#defaults-per-environment).

Domain pages list their own keys (payment gateways, carriers, search, mail); the [configuration reference](configuration.md) lists them all. The key is the config class name in lower case: `cartreminders.enabled`, not `cartReminders.enabled`.

## 4. Theme

Create the Tailwind entry `resources/css/shop.css`:

```css
@import "tailwindcss" source(none);

@source "../../vendor/ignitershop/ignitershop/src/Core/Views/Layouts/shop.php";
@source "../../vendor/ignitershop/ignitershop/src/*/Views/Shop/**/*.php";
/* Add-ons with storefront views, e.g. the Packeta pickup point picker */
@source "../../vendor/ignitershop/packeta/src/Views/Shop/**/*.php";

@import "../../vendor/ignitershop/ignitershop/resources/css/storefront.css";
@import "./theme.css";
```

and `resources/css/theme.css` with the shop's colours, fonts and switches ([Themes](themes.md)). Without a theme the shop uses the neutral defaults.

The package installs the Tailwind standalone CLI as `vendor/bin/tailwind`: a pinned version, downloaded into `.bin/` of the shop on first use and checked against its checksum, no Node. Run from the shop's root (or with `IGNITERSHOP_ROOT` set), it builds `resources/css/shop.css` into `public/assets/css/shop.css`; `--input`/`-i` and `--output`/`-o` choose other files, other arguments (`--minify`, `--watch`) go to Tailwind. Add `/.bin/` to `.gitignore` and these Composer scripts:

```json
"scripts": {
    "assets": ["@php spark publish", "@css:build"],
    "css:build": "vendor/bin/tailwind --minify",
    "css:watch": ["Composer\\Config::disableProcessTimeout", "vendor/bin/tailwind --watch"]
}
```

Until the shop builds its CSS, `php spark publish` puts the package's prebuilt neutral storefront CSS in `public/assets/css/shop.css`, so the storefront renders right after installing. The shop's own build replaces it and is never overwritten by a later publish. The prebuilt CSS knows only IgniterShop's views: add-ons with storefront views (the Packeta picker) and a theme need the shop's own build.

Fonts are self-hosted: a Composer `package` repository for the font (e.g. `@fontsource/<font>`) in the shop's root `composer.json`, a publisher in `app/Publishers` extending `IgniterShop\Core\Libraries\FrontendPublisher` (its `$vendorPath` is relative to `vendor/`), and `@font-face` rules in the theme.

The favicon is the installation's `public/favicon.svg` (with `favicon.ico` and, optionally, `apple-touch-icon.png` next to it). Without a `favicon.svg` the storefront and the admin show the IgniterShop icon (`IgniterShop\Core\Libraries\Favicon`).

## 5. Install

```bash
composer assets          # publish libraries and platform assets, build the CSS
php spark app:init       # publish, migrate --all, seed base data
```

`app:init` is safe to run on every deploy. Create the first superadmin with `php spark staff:create you@example.com` (it prints a one-time password, replaced at the first login; staff logins need working e-mail for their code). Then sign in to `/admin`, fill in Settings (seller, address, bank account, logo, menu, home page) and replace the placeholder legal pages. Without a country pack the shop starts with one tax class at 0 %; set the real rates in the admin under Settings → VAT rates (see [Tax classes and rates](tax.md)).

## 6. Catalogue

Enter products in the admin, or import a catalogue with its images:

```bash
php spark catalog:import path/to/catalog.json
```

`catalog:export` writes the same format from an existing shop ([Catalog import and export](catalog-import.md)), together with the shop's settings (name, logo, menu, home and about page, seller details), the pictures they use and the content pages, so importing that folder brings up the whole shop. `--no-settings` imports only the catalogue.

## 7. What else belongs to the installation

- Code only this shop needs: ordinary CodeIgniter code under `app/` (controllers, views, libraries, routes in `app/Config/Routes.php`). Anything another shop could use goes into IgniterShop instead.
- Its own implementations of the platform's interfaces and listeners to its events, registered from `app/Config/Registrar.php` and `app/Config/Events.php`: see [Extension points](extension-points.md) and [Events](events.md).
- Its tests in `tests/`, run next to the platform's in one `phpunit.xml` (suites `ignitershop` and `installation`).
- Docker and deploy files, cron for `php spark tasks:run`.
