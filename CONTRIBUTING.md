# Contributing to IgniterShop

Thanks for helping. Bug reports, fixes, documentation and new extension points are all welcome. For a larger change, open an issue first so we can agree on the approach before you write the code.

Security problems are not reported in issues: see [SECURITY.md](SECURITY.md).

## Setting up

You need PHP 8.4 with the extensions listed in `composer.json` (`intl`, `mbstring`, `gd`, `dom`, `fileinfo`, …, plus `mysqli` for the tests) and a MariaDB or MySQL server. No Node: the front-end libraries come through Composer.

```bash
composer install
```

The tests run in a throwaway CodeIgniter application that `src/Testing/bootstrap.php` builds in `build/testapp` (the framework's starter app plus the overrides in `src/Testing/app`). They need an empty database of their own; the suite creates the schema itself. Copy `.env.example` to `.env` and set the `database.tests` connection:

```ini
database.tests.DBDriver = MySQLi
database.tests.hostname = 127.0.0.1
database.tests.port = 3306
database.tests.database = ignitershop_test
database.tests.username = root
database.tests.password =
```

Or pass the same settings as environment variables. Composer scripts drop variables with a dot in their name, so use the underscore form (`database_tests_DBDriver`, …), which `composer ci` and `composer test` pass on:

```bash
database_tests_DBDriver=MySQLi database_tests_hostname=127.0.0.1 \
    database_tests_database=ignitershop_test database_tests_username=root \
    database_tests_password= composer ci
```

With the dotted form, call `vendor/bin/phpunit` directly, not a Composer script.

## Checks

`composer ci` must pass before a pull request. It runs, in order:

| Script | What it checks |
|---|---|
| `composer normalize --dry-run` | `composer.json` is normalized |
| `composer test` | PHPUnit |
| `composer cs` | coding standards (php-cs-fixer, CodeIgniter 4 rules); `composer cs-fix` applies them |
| `composer analyze` | PHPStan, Psalm, Rector (`composer rector-fix` applies it) and Deptrac, the allowed dependencies between domains |

The documentation is a MkDocs site built in strict mode: `pip install -r docs/requirements.txt`, then `mkdocs serve`. A new page must be in the `nav` of `mkdocs.yml`.

## Coding rules

The architecture is described in [docs/architecture.md](docs/architecture.md); read it before adding a domain or an extension point. In short:

- `declare(strict_types=1);` in every PHP file; no `empty()`, use explicit checks.
- Class members ordered by visibility: public, protected, private.
- Every identifier is English. User-facing text goes into language files, in both `en` and `sk`.
- No shop name, brand, country, currency or VAT system in the core. Variable behaviour goes behind an interface with a default registered in config; country specifics belong in a country pack ([docs/country-packs.md](docs/country-packs.md)).
- Validate all input on the server, declare `$allowedFields` on models, escape all output with `esc()`, use the Query Builder with bindings. Public identifiers are ULIDs or signed URLs. Money is never a float ([docs/domain-model.md](docs/domain-model.md)).
- Views: no business logic, no `<script>` blocks or inline handlers (htmx boost and the CSP); behaviour lives in Alpine components (CSP build) and bundle scripts.
- Tests are `final` classes; anything touching the database extends `IgniterShop\Testing\DatabaseTestCase`.
- The package's own tests run a shop whose default language is English, with Slovak as the second one; inside an installation the same tests run in its default language (Slovak in a Slovak shop). Assert copy with `lang('Domain.key')`, never a literal in one language; a test of a language-specific behaviour (switching, `/sk/` URLs) sets the locale itself. `tests/unit/Testing/TranslationsTest.php` fails when a key, a file or a placeholder exists in one language and not the other.
- Migrations use the Forge builder, are dated in the past and after the migrations they depend on.

## Public or internal

Every class is public or internal ([docs/public-api.md](docs/public-api.md)), and a change to a public one is a promise kept across versions. When you add a class:

- It is public if its folder is (`Contracts/`, `Data/`, `Enums/`, `Exceptions/`, `Config/`, `Entities/`, `Models/`, `Drivers/`, `Database/Seeds/`, `src/Testing`), if a config names it as an implementation, or if a contract's signature uses it. Public classes stay open for extension, except value objects and static helpers, which are `final`.
- Anything else is internal: write `@internal` in its docblock. php-cs-fixer then makes it `final`; if the platform has to extend or mock it, add `@no-final` with the reason.
- A class another package needs to call (a service, a library) becomes public only on purpose: remove `@internal` and `final`, and add it to the list in docs/public-api.md.
- Renaming or removing anything public, or changing its signature, needs a line in CHANGELOG.md saying what an installation has to change.

## Commits and pull requests

Commits follow [Conventional Commits](https://www.conventionalcommits.org/) (`feat(catalog): …`, `fix(cart): …`), imperative mood, in English. Pull requests are squash-merged. Every user-visible change gets a line in the Unreleased section of [CHANGELOG.md](CHANGELOG.md); a change an installation has to act on also says what to do.

## AI-assisted contributions

AI tools are welcome as long as a person stands behind the result:

- Say so. If a tool wrote a significant part of a change, name it in the pull request description and end each such commit with an `Assisted-by: <tool> (<model>)` trailer.
- Understand what you submit. You should be able to explain every line without asking the tool, and the change must pass `composer ci` before you open the pull request.
- No unattended agents. Pull requests and issues an agent opened without a person reviewing them first are closed.

The maintainers use Claude Code on their own machines to assess issues and prepare fixes. Its issue comments are marked as automated assessments, its pull requests name it, and a maintainer reviews and merges every one of them.

## Releasing

Maintainers release from the default branch once `composer ci` is green:

1. In [CHANGELOG.md](CHANGELOG.md), rename the Unreleased section to the new version and date (`## [1.2.0] - 2027-01-15`), and open a new empty Unreleased section above it.
2. Tag the release commit `vX.Y.Z` (Semantic Versioning) and push the tag; publish a GitHub release with the CHANGELOG section as its notes.
3. Packagist picks the tag up through the repository's GitHub webhook; check that the version appears there. Country packs and add-ons are released the same way from their own repositories, with their `ignitershop/ignitershop` constraint raised when they need the new version.
