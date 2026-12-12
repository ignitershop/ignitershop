# Country packs

!!! note
    The Slovak country pack and the add-ons are not published yet; they follow after IgniterShop 0.1.

IgniterShop assumes no country. Whatever differs from one country to the next sits behind an interface or a config value with a neutral default, and a **country pack** is a Composer package that fills those in for one country: tax rates, payment QR codes, public holidays, formats of business identifiers, invoicing obligations, legal texts and integrations with local services.

A shop installs the pack of the country it sells from:

```
composer require ignitershop/country-sk
```

A shop that needs no pack runs on the neutral defaults and sets the rest in its own config.

## How a pack plugs in

A pack is plain CodeIgniter code under one PSR-4 namespace, for example `IgniterShop\Slovakia`. CodeIgniter discovers Composer packages by their namespaces (`Config\Modules::$discoverInComposer`), so the pack needs no registration in the shop:

| File in the pack | What it does |
|---|---|
| `src/Config/Registrar.php` | registers the pack's implementations in the platform's configs: one static method per config class, returning the keys to merge in |
| `src/Config/Routes.php` | routes of the pack (webhooks of a local service, its admin screens) |
| `src/Config/Events.php` | reacts to platform [events](events.md) |
| `src/Database/Migrations/` | tables of the pack; `php spark app:init` runs the migrations of every namespace |
| `src/Language/<locale>/` | texts of the pack, in every locale it supports |

Registrar values are merged with `array_merge()`: a string key replaces the default as a whole, a list is appended to it. A pack therefore *adds* a provider to a list (`providers`, `seeders`) and *replaces* a single driver (`calendar`).

```php
namespace IgniterShop\Slovakia\Config;

class Registrar
{
    public static function Install(): array
    {
        // appended to the platform's seeders, run by app:init
        return ['seeders' => [\IgniterShop\Slovakia\Database\Seeds\VatRateSeeder::class]];
    }
}
```

A pack, like every part of the platform, is not enabled or disabled in the database. It is on when it is installed and off when it is removed from `composer.json`.

## Rules for the platform

- Core code never names a country, a currency or a law. A default that has to exist is neutral (no QR code, weekends as the only days of rest, any well-formed identifier is accepted) or comes from the shop's settings (the seller's country).
- What a pack may replace is an interface with a default implementation named in a domain's config. A new country-specific need means a new interface in the core first, then the implementation in the pack.
- The platform's tests pass without any pack (`composer test` in the package). A test that depends on a default pins it in the test, so it also passes inside an installation that has a pack installed.

## Writing a pack

1. A Composer package that requires `ignitershop/ignitershop`, with one PSR-4 namespace on `src/`.
2. `src/Config/Registrar.php` with a method for each platform config the pack extends.
3. Implementations of the platform's interfaces; seeders for the country's base data (tax rates, legal page placeholders), added to `Install::$seeders`.
4. Language files for every locale the pack supports, English included.
5. Tests next to the pack, run on their own (below).

The Slovak pack, `ignitershop/country-sk`, is the reference. [Extension points](extension-points.md) lists every interface a pack can implement and what the Slovak pack implements.

## Testing a pack or an add-on

A pack, and any other package built on IgniterShop (a payment gateway, a carrier), runs its tests from its own folder or repository, the same way IgniterShop runs its own. IgniterShop ships what that takes in the `IgniterShop\Testing` namespace (`src/Testing`), as CodeIgniter ships `CodeIgniter\Test` and its test bootstrap:

| In `IgniterShop\Testing` | What it is |
|---|---|
| `bootstrap.php` | the test bootstrap: builds a throwaway shop application in the package's `build/testapp` (the framework's starter `app/`, IgniterShop's overrides from `src/Testing/app`, then the package's own from `tests/_app/app` if it has one), publishes the front-end assets and starts CodeIgniter's test bootstrap. The package under test is the Composer root package, so CodeIgniter discovers its namespace like any other |
| `DatabaseTestCase`, `AdminFeatureTestCase` | bases for database and admin feature tests: the schema of every namespace is built once per run, each test runs in a transaction rolled back afterwards |
| `Cart\CartFixtures`, `Orders\OrderFixtures`, `Orders\SignsUrls`, `Invoices\InvoiceFixtures`, `Inquiries\InquiryFixtures`, `Payments\OnlineGatewayFixtures`, `Tax\TaxRatesSeeder` | fixtures to build a catalogue, carts, orders, invoices and requests of any type with, and an online payment method on `Payments\FakeGateway` (a gateway that talks to no one) |
| `Feeds\FeedItems` | demo feed items and the XML a feed driver writes for them, for testing a feed driver |
| `LocalEnv` | drops settings a developer keeps in `.env` for local work, so tests start from the config defaults |
| `PublicApi` | lists the platform's `@internal` classes a package's code uses, for a test that keeps the package on the [public API](public-api.md) |
| `Locales` | the test shop's default and second language (`Locales::default()`, `Locales::second()`), so a test passes whatever language the shop under test defaults to |
| `SampleIban` | a random IBAN with correct check digits (`SampleIban::generate('DE')`, compact with `false` as the second argument), the same valid one every time for output you compare (`SampleIban::fixed()`) and a deliberately invalid copy of one (`SampleIban::invalid($iban)`), so tests use no real account number |
| `Payments\BankAccount` | the shop's bank account in a test, as bank transfer is not offered without an IBAN and a shop's config has none: `BankAccount::with()` puts the fixed sample IBAN (or the one you pass) in `Seller.iban`, `without()` removes it from the settings and the config to test the hidden state, `configure($iban)` sets `payments.bankIban`. `Orders\OrderFixtures` calls `ensure()` when it builds checkout data (`checkoutData()`, `placeOrder()`) for bank transfer: it writes the sample IBAN into `Seller.iban` when the shop has none, and leaves it alone after `without()`. `restore()` puts a changed config back, forgets `without()` and resets the settings service; `DatabaseTestCase::tearDown()` calls it, a test that is not one calls it in its own `tearDown()`. The setting rolls back with the test |
| `Translations` | lists the keys, files and placeholders one language of a package has and another lacks, for a test that keeps its language files complete: `Translations::gaps(__DIR__ . '/../../src')` |

These classes extend PHPUnit and CodeIgniter's test classes, which a shop does not install: they are for the package's `require-dev` only. A package that uses them requires PHPUnit for development, most simply with `codeigniter4/devkit`.

What the package needs:

- `composer.json`: `codeigniter4/devkit` in `require-dev`, its own test support in `autoload-dev` and a `test` script. IgniterShop ships its front-end libraries, so no `npm-asset/*` repositories are needed.
- `phpunit.xml.dist` with `bootstrap="tests/bootstrap.php"` and the tests in `tests/`.
- `tests/bootstrap.php`:

    ```php
    require __DIR__ . '/../vendor/ignitershop/ignitershop/src/Testing/bootstrap.php';

    // Local settings of the package's own configs, if any
    IgniterShop\Testing\LocalEnv::forget('kros');
    ```

- The test shop's default language is English, with Slovak as the second one. A package whose tests need another default (a country pack) sets it in `phpunit.xml.dist`: `<php><const name="IGNITERSHOP_TEST_LOCALE" value="sk"/></php>`.
- A MariaDB or MySQL test database in a `.env` in the package root (`database.tests.*`, or the `database_tests_*` environment variables). While the package is developed inside an installation (`packages/<name>`) without a `.env` of its own, the installation's is used.

Then `composer install` and `composer test` in the package. While the package is developed next to IgniterShop, a `path` repository (`../ignitershop`) installs IgniterShop from the neighbouring folder; the package's CI workflow drops it and installs the released IgniterShop. The Slovak pack's `composer.json`, `phpunit.xml.dist`, `tests/bootstrap.php` and `.github/workflows/tests.yml` are a working example.

## Coding standards and static analysis

A package built on IgniterShop runs the same checks as IgniterShop itself: php-cs-fixer, PHPStan (level 6 with CodeIgniter's extension and some strict rules), Psalm and Rector. The rules live in `src/Testing`, so they are one set for every package and cannot drift apart:

| In `src/Testing` | What it is |
|---|---|
| `phpstan.neon` | the shared PHPStan parameters: level, strict rules, CodeIgniter's extension with the platform's config namespaces and services |
| `rector.php` | the shared Rector sets and rules |
| `php-cs-fixer.php` | CodeIgniter's coding standard (`codeigniter4/devkit`), built from the package's `Finder` |
| `analysis.php`, `psalm_autoload.php` | the bootstrap of the tools: the throwaway application and the framework, without assets and database; Psalm's also loads the helper files |

The package keeps a short config of its own for each tool, which includes the shared one and adds its paths, its own services and its ignored errors (each with a comment saying why). Copy them from the Slovak pack: `phpstan.neon.dist`, `psalm.xml`, `rector.php` and `.php-cs-fixer.dist.php`, plus `codeigniter/phpstan-codeigniter` and `phpstan/phpstan-strict-rules` in `require-dev`. Then, in the package:

- `composer cs` and `composer cs-fix`: coding standards;
- `composer analyze`: PHPStan, Psalm and Rector (`composer rector-fix` applies Rector's changes);
- `composer ci`: all of it with the tests, as CI runs it (`.github/workflows/analysis.yml` and `tests.yml`).

PHPStan cannot see when a package uses the platform's `@internal` classes (they share the root namespace `IgniterShop`); the package's `PublicApiTest` checks that (see [Public API](public-api.md)).
