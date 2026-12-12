# Quick start

The fastest way to a running shop is the skeleton, `ignitershop/skeleton`: a CodeIgniter 4.7 application with IgniterShop wired in (config, layouts, scheduled jobs, `route_to()`, the Tailwind entry and an empty theme), in the platform's neutral default theme.

!!! note
    The skeleton requires `ignitershop/ignitershop` `^0.1` from Packagist, so `create-project` works from the first release on. Until then, follow [Building a shop](building-a-shop.md).

You need PHP 8.4 with the extensions listed in [Requirements](requirements.md), Composer 2 and an empty MariaDB or MySQL database. No Node.

## Install

```bash
composer create-project ignitershop/skeleton myshop
cd myshop
```

`create-project` copies the template `env` to `.env` and writes a new encryption key into it. Set the database connection (`database.default.*`) in `.env`; the other defaults run the shop locally in development on `http://localhost:8080/`. Then:

```bash
php spark app:init       # publish the assets, migrate, seed the base data
php spark serve          # http://localhost:8080/
```

The storefront is at `/`, the admin at `/admin`. Until the shop builds its own CSS, `app:init` publishes IgniterShop's prebuilt storefront CSS, so the storefront renders right away.

## Sign in

**Locally:** in development on the development host (`dev.host`, `localhost` in the skeleton's `.env`), `app:init` creates the dev users `superadmin`, `admin` and `customer` (password `password123`, addresses such as `customer@localhost.test`: the dev host, with `.test` added when it has no dot), and the login page signs in as any of them with one click, for a browser on the same machine. They are never created in production.

**On a server:** create the first superadmin with

```bash
php spark staff:create you@example.com [--group superadmin|admin]
```

It prints a one-time password; the first login asks for a new one. Staff confirm every login with a code sent by e-mail, so configure mail first (`email.*` in `.env` or Settings › E-mail, see [Mail](mail.md)). Further staff are invited from the admin, under Staff. An invite needs an address without an account: one that registered in the shop but was never activated blocks the invite until `users:prune-inactive` deletes it (after `Auth::$inactiveAccountDays` days), or until it is activated.

## Make it yours

| What | Where |
|---|---|
| Name, logo, seller details | the admin, Settings (or `shop.name`, `shop.logo` in `.env`) |
| Look | `resources/css/theme.css` (tokens, fonts, switches, see [Themes](themes.md)), then `composer css:build`, or `composer css:watch` while working on it |
| Language, time zone and other config | `app/Config/Registrar.php` or `.env` (see [Configuration](configuration.md)) |
| Tax rates | Settings › VAT rates, or a country pack ([Tax classes and rates](tax.md)) |
| Country specifics | a country pack, e.g. `composer require ignitershop/country-sk` ([Country packs](country-packs.md)) |
| Payment gateway, carrier, search engine | an add-on, e.g. `ignitershop/comgate`, `ignitershop/packeta`, `ignitershop/meilisearch` ([Add-ons](add-ons.md)) |

!!! note
    The Slovak country pack and the add-ons are not published yet; they follow after IgniterShop 0.1.

After installing a country pack or an add-on, run `php spark app:init` again; an add-on with storefront views also needs its `@source` line in `resources/css/shop.css` and a `composer css:build`.

[Building a shop](building-a-shop.md) explains what the skeleton contains, for a shop started from the CodeIgniter app starter or an existing application, and what to set before going live.
