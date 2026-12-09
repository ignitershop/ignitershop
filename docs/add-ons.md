# Add-ons

!!! note
    The Slovak country pack and the add-ons are not published yet; they follow after IgniterShop 0.1.

The platform ships what every shop needs and names no outside provider. An integration with one provider (a payment gateway, a carrier, a search engine) is an add-on: a Composer package that a shop requires next to IgniterShop. Like a [country pack](country-packs.md) it is plain CodeIgniter code discovered by its namespace; nothing is enabled or installed by hand:

- its `Config/Registrar.php` registers its implementations in the platform's configs (payment drivers in `Payments::$drivers`, carriers and shipping drivers in `Shipping::$carriers` and `::$drivers`, a search engine in `Search::$engine`) and its base data under its own key in `Install::$seeders`, which `php spark app:init` runs after the platform's ([Install data](install-data.md));
- its migrations, language files, views and commands are discovered like a domain's;
- its scripts are copied into the shop's `public/assets` by its own publisher (`php spark publish`, part of `app:init`);
- a carrier's origins reach the Content-Security-Policy through the Shipping domain, a gateway's through the Payments domain ([Layout extensions](layout-extensions.md)).

Removing an add-on removes its drivers; payment and shipping methods that still use their codes are left out of checkout and logged until they are switched to another driver.

## Official add-ons

| Package | Namespace | What it adds | Documentation |
|---|---|---|---|
| `ignitershop/meilisearch` | `IgniterShop\Meilisearch` | Meilisearch as the [search engine](search.md): relevance, typo tolerance, highlights, facet counts | [Meilisearch](meilisearch.md) |
| `ignitershop/comgate` | `IgniterShop\Comgate` | The Comgate payment gateway (driver `comgate`): cards, Apple Pay, Google Pay and bank buttons, notifications, refunds | the package's `README.md` |
| `ignitershop/packeta` | `IgniterShop\Packeta` | The Packeta carrier (`packeta`, drivers `packeta_pickup` and `packeta_home`): the pickup point widget at checkout, packets, labels, tracking | the package's `README.md` |

Install one with Composer, then run `php spark app:init` (migrations, its base data, its assets):

```
composer require ignitershop/comgate ignitershop/packeta
php spark app:init
```

An add-on with storefront views that use Tailwind classes (the Packeta picker) also goes into the sources of the shop's Tailwind entry, next to IgniterShop's views ([Themes](themes.md)):

```css
@source "../../vendor/ignitershop/packeta/src/Views/Shop/**/*.php";
```

## Writing an add-on

Start from the contract of the domain it plugs into: [Payments](payments.md) for a gateway, [Shipping carriers](shipping-carriers.md) for a carrier, [Search](search.md) for an engine, and the [extension points](extension-points.md). Keep the provider's credentials in `.env` and its settings in a config class of its own (`Config/<Name>.php`). Test it on its own against IgniterShop's test support, as described in [Country packs](country-packs.md#testing-a-pack-or-an-add-on), and give it the same coding standards and static analysis as IgniterShop ([shared configs](country-packs.md#coding-standards-and-static-analysis), `composer analyze` and `composer cs`); IgniterShop's `IgniterShop\Testing\Payments\FakeGateway` stands in for a gateway in tests of what the platform does with any gateway.
