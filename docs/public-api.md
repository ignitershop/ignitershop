# Public API

An installation, a country pack or an add-on builds on part of IgniterShop: it implements interfaces, reads entities, calls a few services and listens to events. That part is the **public API**, and it is what the version number promises. Everything else is **internal**: the platform may change it in any release.

The rule follows CodeIgniter's own packages (Shield, Settings, Tasks, Queue): code is public unless its docblock says `@internal`, and the public part is extended the CodeIgniter way, through config, registrars and subclasses.

## The promise

- **Patch releases** (0.1.1) never break the public API.
- **While IgniterShop is 0.x**, a minor release (0.1 → 0.2) may break it; every such change is listed in the package's `CHANGELOG.md` with what to do. From 1.0 on, only a major release breaks it ([Semantic Versioning](https://semver.org/)).
- **Internal code** may change in any release, without notice.

Breaking means: a public class, interface, method, property, constant, config key, event, slot, route, table or column is removed or renamed, a method gets a required parameter or a narrower parameter type, a return type gets wider, or an interface gets a new method. Adding things (a class, an optional parameter, a config key, an event argument at the end) is not breaking.

## What is public

| What | Where | You may |
|---|---|---|
| Interfaces | every `Contracts/*Interface` ([Extension points](extension-points.md)) | implement them, type against them |
| Value objects | every class in `Data/` | create and read them |
| Enums | every `Enums/` | use the cases |
| Exceptions | every `Exceptions/` | catch, throw and extend them |
| Config classes | every `Config/` class except `Registrar`: its properties, their types and meaning ([Configuration reference](configuration.md)); the `.env` keys; the service names of `Config\Services` (`service('search')`, `service('richText')`, …) | set them from your Registrar or `.env`, extend a config class |
| Entities and models | every `Entities/` and `Models/` class: the attributes, public methods and finders; the tables and columns behind them | read and write through them, reference the tables |
| Drivers | every `Drivers/` class (payment and shipping drivers, carriers, feeds, mail providers) | register them, extend them (a carrier's drivers may extend `FlatRate`) |
| Registered implementations | every class the platform names in a config, by default or from a domain's Registrar (`MarkdownText`, `LocalFileStore`, `NoDiscount`, the admin search providers, the sitemap providers, …) | name them in your config, extend them to change a detail |
| Controllers | every `Controllers/` class: the public actions and protected methods, and the route names and URLs that lead to them ([Overriding a controller](#overriding-a-controller)) | extend them and point the route at your subclass |
| Seeders | every `Database/Seeds/` class, by name | list, replace or extend them in `Install::$seeders` ([Base data of a new shop](install-data.md)) |
| Services and libraries for other packages | listed [below](#services-and-libraries) | call them |
| View models in a contract | `Shop\ViewModels\ProductSummary`, `ProductRating`, `ImageView`, `InstagramPost` | create and read them |
| Test support | `IgniterShop\Testing` ([Testing a pack or an add-on](country-packs.md#testing-a-pack-or-an-add-on)) | use it in your tests |
| Not classes | [events](events.md) (names and payloads), [page slots](slots.md) (names and parameters), [layout cells and registries](layout-extensions.md), the helpers (`icon`, `money`, `dev`, `format`, …), route names and URLs, filter aliases, permission names, spark command names, validation rule names, language keys, the layout views an installation names in `Config\Layouts` | rely on them |

### Services and libraries

Most of `Services/` and `Libraries/` is internal. These are public, because packages are meant to call them or they appear in a public signature:

| Class | For |
|---|---|
| `Core\Libraries\Schedule` | `register()` in the installation's `Config\Tasks` |
| `Core\Libraries\FrontendPublisher` | the base of a publisher (an installation's fonts) |
| `Core\Libraries\WeekendCalendar` | the default working day calendar; extend it for national days of rest |
| `Core\Libraries\Language`, `ShopLocales`, `LocalisedRoutes`, `ShopCurrency` | the shop's languages, storefront routes in every language, the shop's currency |
| `Core\Libraries\PlatformVersion` | the installed IgniterShop version: `PlatformVersion::installed()->label()` is the release tag (`0.1.0`), or `dev` with the short commit (`dev@1a2b3c4`) for a branch or path install; `isRelease()`. The admin footer and `app:init` show it; keep it off the storefront and out of response headers |
| `Core\Libraries\ClientAddress` | the client part of a rate limit key: `ClientAddress::key($request->getIPAddress())` counts an IPv6 client by its /64, as every throttle of the platform does |
| `Admin\Libraries\SearchTerm` | `LIKE` patterns and words for an admin search provider |
| `Audit\Services\AuditLogger` | `log()` and `diff()`: an audit log entry for a change a package stores outside the platform's audited models, e.g. a product extension's field as `product.updated` in the product's history |
| `Catalog\Services\StockService`, `Catalog\Libraries\StockReference` | the only way to change stock ([Stock](stock.md)) |
| `Catalog\Libraries\ProductExtensionRegistry` | what `service('productExtensions')` returns ([Product extensions](catalog-admin.md#product-extensions)) |
| `Languages\Services\ShopLanguages`, `Languages\Libraries\TableTranslationCoverage` | the enabled languages; the base of a translation coverage provider |
| `Mail\Libraries\Mailer` | what `service('email')` returns |
| `Inquiries\Services\InquiryRequests`, `Inquiries\Libraries\InquiryProducts`, `InquiryTypeRegistry` | sending a request of a type; the products a type accepts; what `service('inquiryTypes')` returns ([Inquiries and quotes](inquiries.md)) |
| `Orders\Services\OnlinePayments`, `Orders\Services\Shipments` | what a gateway's notification or a carrier's sync hands over to |
| `Payments\Libraries\PaymentReference`, `GatewayContentSecurity` | an order's payment reference; the CSP origins of a payment driver |
| `Search\Libraries\Highlight`, `IndexerRegistry` | highlighted search snippets; what `service('searchIndexers')` returns |
| `Settings\Services\SellerSettings`, `VatMode` | the seller's details and home country; whether VAT is charged |
| `Shipping\Libraries\CarrierRegistry` | the carriers, by code |
| `Shop\Libraries\CategoryUrl` | the storefront URL of a category, `CategoryUrl::for($categoryViewOrId, $locale = null)`: the path of its slugs, `/c/home/kitchen`; use it instead of `url_to('shop-category', …)` |
| `Shop\Libraries\PageAlternates` | what `service('pageAlternates')` returns |
| `Tax\Libraries\RateSchedule` | the dated rates of a tax class (part of `TaxClassSummary`) |

A package that needs something internal asks for it in an issue: the answer is a new contract, event or slot, or a class moved into this list.

## What is internal

Everything else, marked `@internal` in its docblock: view cells, filters, commands, queue jobs, publishers, bundles, validation rule classes, migrations, `Config\Registrar` classes, the view models that are not listed above, and the services and libraries that are not listed above. Views are internal too: their markup and variables change with the screens, and so does the data a controller passes to its view. A subclass that adds to a page renders its own view rather than relying on the variables of the platform's.

Internal does not mean hidden. A filter alias, a command name, a route or a cell registered in a slot is public by its name; only the class behind it is internal. To change what it does, register your own class under the name, as you would with a driver.

## Extending by inheritance

These are meant to be extended:

- `Core\Controllers\BaseController`, for the installation's controllers.
- `Inquiries\Controllers\InquiryController`, the abstract base of a request type's form controller ([Inquiries and quotes](inquiries.md#adding-a-request-type)).
- Every controller, to change a page or an action ([below](#overriding-a-controller)).
- `Core\Libraries\FrontendPublisher`, `Core\Libraries\WeekendCalendar`, `Languages\Libraries\TableTranslationCoverage`, `Feeds\Drivers\XmlFeed`, `Inquiries\Drivers\BaseInquiryType`.
- Drivers, registered implementations, seeders, config classes and exceptions.

Models and entities are public to use, but the platform creates its own (`model()`, `new`); a subclass of a platform model does not replace it. Any other class is not supported for extension, even where PHP would allow it.

## Overriding a controller

Controllers are open, as in Shield: the CodeIgniter way to change a page is to extend its controller and point the route at the subclass. Routes in the installation's `app/Config/Routes.php` win over the routes the platform's domains register for the same URL, so redefine the route there with the same name, and the same filters if it has any (the platform's options are not merged in):

```php
// app/Controllers/Admin/WishlistController.php
namespace App\Controllers\Admin;

use IgniterShop\Wishlist\Controllers\Admin\WishlistController as BaseWishlistController;

class WishlistController extends BaseWishlistController
{
    public function index(): string
    {
        // your own logic, then the platform's page (or your own view)
        return parent::index();
    }
}
```

```php
// app/Config/Routes.php
$routes->get('admin/wishlist', '\App\Controllers\Admin\WishlistController::index', [
    'as'     => 'admin-wishlist',
    'filter' => 'permission:wishlist.manage',
]);
```

A storefront page exists once per language; register its route with `IgniterShop\Core\Libraries\LocalisedRoutes::add()` as the domain does, so every language variant points at your class. `php spark routes` shows which handler each URL ends up with.

What a subclass may rely on: the public actions (their parameters and return types), the protected methods and properties, and the route names and URLs. Private methods and the data passed to views are internal; a subclass that needs different view data renders its own view.

## `final`

`final` follows from the above, and the tools keep it so:

- **Internal classes are final.** php-cs-fixer's `final_internal_class` rule (part of the CodeIgniter coding standard) adds `final` to every concrete `@internal` class. Where the platform itself extends or mocks one, the docblock says `@no-final` with the reason (`TaxService`, mocked in tests).
- **Public classes are open**, controllers included, so they can be extended the CodeIgniter way, with two exceptions that are final: value objects (`Data/`, the public view models, `StockReference`, `RateSchedule`), which are created and read but never specialised, and classes with only static methods (`Schedule`, `ShopCurrency`, `Highlight`, …).
- Abstract classes are never final.

## How it is checked

- **An installation** (namespace `App`) is checked by PHPStan: using an `@internal` class from outside the `IgniterShop` namespace is an error (`*.internalClass`).
- **Add-ons and country packs** share the root namespace `IgniterShop`, so PHPStan cannot tell them from the platform. Each one runs `IgniterShop\Testing\PublicApi` in its tests instead:

    ```php
    public function testUsesNoInternalClassOfThePlatform(): void
    {
        $this->assertSame([], PublicApi::violations(dirname(__DIR__, 2) . '/src', 'IgniterShop\Acme\\'));
    }
    ```

    It lists every class, interface, trait or enum the package's `src/` names outside its own namespace that is marked `@internal`. The add-ons in this repository (`country-sk`, `meilisearch`, `comgate`, `packeta`) have this test.
- **Tests** may use internals: PHPStan ignores internal use in the packages' `tests/`. An add-on's tests that do may need changes after a minor release.

An add-on follows the same rules for its own code: its configs, drivers, registered implementations, data, enums, exceptions, entities, models, seeders and the classes its `Config\Services` returns are public, the rest is `@internal`.
