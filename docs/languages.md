# Languages

Domain `Languages`: which languages the shop runs in, and what is left to translate.

## Available and enabled languages

- **Available:** every language the installation supports, `App::$supportedLocales`. Each one needs its language files.
- **Default:** `App::$defaultLocale`. It is always on.
- **Enabled:** the admin switches further languages on in **Settings › Languages** (`admin/settings/languages`, permission `admin.settings`). The choice is stored as `setting('Languages.enabled')`; the config default is `Config\Languages::$enabled = []`, so a fresh shop runs in the default language only.

`IgniterShop\Languages\Services\ShopLanguages` answers all of this: `available()`, `enabled()`, `additional()`, `isEnabled()` and `enable()`. `enable()` fires `settings.saved` (group `Languages`), so the change lands in the audit log like every other settings save.

Admin forms with translations use `enabled()`: the catalog, pages, discounts, payment and shipping methods. Switching a language off hides it from the forms but keeps its texts. A form only saves the languages it showed, so it never deletes a hidden language's texts.

## Language names

Admin forms, tabs and notices name a language with `IgniterShop\Core\Libraries\LanguageNames::name($locale)`: its name from PHP's intl in the current language, with a capital first letter ("Slovak" in English, "Slovenčina" in Slovak). A second argument names it in another language. No language file lists the names, so every locale a shop adds gets one; without intl, or for a code intl does not know, the upper-cased code stands in.

## Storefront URLs

The default language has no prefix, the others live under `/<locale>/`. A product is `/p/<slug>`; a category is the path of its slugs from the top down, `/c/home/kitchen/pans`, each language using its own slugs (`/en/c/home/kitchen/pans`). Slugs are unique per language, so the last one finds the category; a path that is not its real one (the old flat `/c/pans`, a wrong parent, a category moved to another parent) redirects with 301 to the real one and keeps the query string. Build the link with `CategoryUrl::for()`.

## Missing translations

- **Overview:** the settings page shows, per enabled language, how many records of each kind still lack a translation, with a progress bar and a link to fill them in. Products link to the product list filtered with `?missing=<locale>`.
- **Dashboard:** a notice per incomplete language, for staff with `admin.settings`, through `IgniterShop\Admin\Contracts\DashboardNoticeProviderInterface`.

A domain reports its own records with a class implementing `IgniterShop\Languages\Contracts\TranslationCoverageInterface`. It registers the class from its Registrar:

```php
public static function Languages(): array
{
    return ['coverageProviders' => [ProductCoverage::class]];
}
```

For the usual layout, a table plus `<x>_translations` with one row per record and locale, extend `IgniterShop\Languages\Libraries\TableTranslationCoverage`:

- set `$table`, `$translationTable`, `$foreignKey`, `$label` (a language line) and `$route`;
- override `narrow()` to leave out records that need no translation, such as archived or inactive ones;
- override `url()` to link to a filtered list.

The domains that report today:

| Domain | Records counted |
|---|---|
| Catalog | products (not archived), categories, options, option values |
| Pages | published pages |
| Discounts | active discounts |
| Payments | active payment methods |
| Shipping | active shipping methods |

## Overriding the platform's texts

A country pack or an installation changes a text of the platform without touching the package: it ships a language file **with the same name** as the domain's, holding only the keys it changes.

```php
// <pack>/src/Language/sk/Returns.php
return [
    'withdrawal' => [
        'madeToMeasure' => '… zákon č. 108/2024 Z. z. právo na odstúpenie od zmluvy vylučuje. …',
    ],
];
```

A pack also names its namespace in `IgniterShop\Core\Config\Texts::$overrides`, from its Registrar (a list, so it is appended):

```php
public static function Texts(): array
{
    return ['overrides' => ['IgniterShop\Slovakia']];
}
```

`lang('Returns.withdrawal.madeToMeasure')` then returns the pack's text and every other key of `Returns` stays the domain's. A pack that supports several locales ships the file for each of them.

How it works: CodeIgniter loads `Language/<locale>/<File>.php` from every namespace and merges them with `array_replace_recursive()`, so a file read later wins key by key. It reads them in the order the namespaces were registered, which for Composer packages follows their names and not who builds on whom: left alone, a pack would win over some domains and lose to others. The platform's language service (`IgniterShop\Core\Libraries\Language`, behind `lang()` and `service('language')`) therefore fixes the order:

1. every other namespace: the framework, its translations, the platform's domains, other packages;
2. the namespaces of `Texts::$overrides`, in the listed order;
3. the application's own `app/Language`, always last.

So a pack overrides the platform, and the installation overrides both; an installation needs no config for its `app/Language`. When two packs change the same key, the one listed later wins.

Use it for wording that depends on the country (citations of national law, names of authorities) and for an installation's own tone. Do not use it for values: numbers of days, limits and prices are config, and the texts take them as parameters.

A pack pins its overrides with a test, as the Slovak pack does (`tests/unit/LegalTextsTest.php` in `ignitershop/country-sk`).

## Not yet

The storefront is routed in the default language only (`Shop::$localeUrlPrefixes`). The next step routes the enabled languages: `/en/…` URLs, a language switcher, hreflang links and the sitemap.
