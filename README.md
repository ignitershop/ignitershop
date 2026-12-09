<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/ignitershop-lockup-dark.svg">
  <img src="docs/assets/ignitershop-lockup-light.svg" alt="IgniterShop" height="40">
</picture>

# IgniterShop

An e-commerce platform for CodeIgniter 4: catalogue, cart, checkout, orders, invoices, payments, shipping, customer accounts, reviews, wishlists, discounts and an admin. Server-rendered with htmx and Alpine.js (CSP build), Tailwind CSS on the storefront, Tabler in the admin, no Node.

A shop is a CodeIgniter application that requires this package and adds its own config, theme and brand. Country specifics (tax rates, payment QR codes, holidays, legal texts, local integrations) come from a country pack, see [docs/country-packs.md](docs/country-packs.md). Start with [docs/index.md](docs/index.md), then [docs/architecture.md](docs/architecture.md) and [docs/building-a-shop.md](docs/building-a-shop.md).

The documentation is also an HTML site: `pip install -r docs/requirements.txt`, then `mkdocs serve` in this directory.

```
src/Core/   IgniterShop\Core: registrar, filters, CSP, layouts, error pages, bundles, publishers, helpers, app:init
src/<Name>/ IgniterShop\<Name>: Catalog, Cart, Checkout, Orders, Invoices, Payments, Shipping, …
src/Testing/ IgniterShop\Testing: test bootstrap, test cases and fixtures, for these tests and add-ons' (require-dev only)
resources/  the storefront core styles (css/storefront.css)
public/     the platform's scripts and styles, published into the shop's public/assets
tests/      unit, database and feature tests (composer test, see src/Testing)
docs/       documentation
```

## Requirements

- PHP 8.4 or newer with the extensions `ctype`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `mysqli`, `openssl` and `xmlwriter` (`zip` optional).
- CodeIgniter 4.7 and Composer 2. No Node.
- MariaDB 10.6 or newer, or MySQL 8.0.21 or newer (`JSON_VALUE`). Tested on MariaDB 11.4 and MySQL 8.4. PostgreSQL, SQLite and SQL Server are not supported.

Details: [docs/requirements.md](docs/requirements.md).

## Installation

A new shop starts from the skeleton: `composer create-project ignitershop/skeleton myshop`, see [docs/quick-start.md](docs/quick-start.md). To add IgniterShop to an application of your own:

IgniterShop has no release yet and is not on Packagist, so require it from its Git repository:

```json
"repositories": {
    "ignitershop": {"type": "vcs", "url": "<this repository's URL>"}
},
"require": {"ignitershop/ignitershop": "dev-develop"},
"minimum-stability": "dev",
"prefer-stable": true
```

No other repository is needed. The front-end libraries (htmx, Alpine.js CSP and sort, Tabler, the Inter font and the Tabler Icons the platform uses) ship inside the package (`resources/libraries`) and `php spark publish` copies them to `public/assets/vendor`; the Tailwind standalone CLI comes as `vendor/bin/tailwind`, and a prebuilt neutral storefront CSS stands in until the shop builds its own. [docs/building-a-shop.md](docs/building-a-shop.md) walks through the rest: config, theme, the optional full icon set, `php spark app:init`.

## Status and licence

IgniterShop was developed inside its first installation and runs that shop. It has no stable release yet: until 1.0, minor versions may break an installation, and [CHANGELOG.md](CHANGELOG.md) says what to change. IgniterShop is released under the MIT licence, see [LICENSE](LICENSE).

Contributions: [CONTRIBUTING.md](CONTRIBUTING.md). Security reports: [SECURITY.md](SECURITY.md). Changes: [CHANGELOG.md](CHANGELOG.md).

IgniterShop is a community project. It is not affiliated with or endorsed by the CodeIgniter Foundation.
