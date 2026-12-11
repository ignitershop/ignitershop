# Extending the layouts

The storefront layout, its scripts and the Content-Security-Policy belong to Core, and Core depends on no domain. A domain that needs something on every page (a consent banner, a carrier's map widget, a chat) registers it from its own `Config/Registrar.php` through the extension points below. An installation or an add-on package uses them in the same way.

Every list is appended to, never replaced (Registrar `array_merge`). Entries are used by their `order` (lower first, 100 when left out), never by the order CodeIgniter discovers the domains in, which is reverse alphabetical. Check the merged result with `php spark config:check ContentSecurity` or `php spark config:check ShopLayout`.

## Content-Security-Policy origins

`IgniterShop\Core\Config\Registrar::ContentSecurityPolicy()` builds a strict policy: everything from the shop's own origin. Third-party origins come from the providers in `IgniterShop\Core\Config\ContentSecurity::$sourceProviders`, each implementing `IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface`:

```php
public static function ContentSecurity(): array
{
    return ['sourceProviders' => [['class' => ChatSources::class, 'order' => 30]]];
}
```

`contentSecurityPolicy()` returns origins by directive, named as the properties of `Config\ContentSecurityPolicy` (`scriptSrc`, `connectSrc`, `imageSrc`, `frameSrc`, `formAction`). The origins are added after the shop's own, provider by provider; an origin two providers name appears once, where it first appeared. The policy is global, because a boosted navigation keeps the policy of the first page.

The policy is built while the config loads, which can be before the database is ready (during an install). A provider must not throw: it returns nothing when it cannot read its settings.

| Provider | Domain | Order | Adds |
|---|---|---|---|
| `Shipping\Libraries\PickupPointAssets` | Shipping | 10 | The pickup point pickers of the registered carriers (e.g. a map widget's script and iframe). |
| `Payments\Libraries\GatewayContentSecurity` | Payments | 15 | The pages of the registered payment gateways a plain form is redirected to (`formAction`), from drivers that implement `ContentSecurityPolicyProviderInterface`. |
| `Consent\Libraries\ToolsContentSecurityPolicy` | Consent | 20 | The measuring tools set in Marketing › Cookies and measuring (Google tag, Meta pixel, Umami). |

## Shop layout: view cells and scripts

`IgniterShop\Core\Config\ShopLayout` lists what the shop layout (`IgniterShop\Core\Views\Layouts\shop`) and its script bundle add for the domains:

| Property | Entries | Where |
|---|---|---|
| `headCells` | view cells, `'Class::method'` or `['cell' => 'Class::method', 'order' => 10]` | End of `<head>`: after the page's own `head` section, before the stylesheets and scripts. A boosted navigation keeps the head, so put here what must load once. |
| `bodyCells` | view cells, same form | End of `<body>`: after the footer, before the scripts. A boosted navigation swaps the body, so put here what must show the current state. |
| `scriptProviders` | classes implementing `IgniterShop\Core\Contracts\ShopScriptProviderInterface` | `ShopScriptsBundle`, after the platform's own storefront scripts (the Consent Mode defaults stay first) and before Alpine. |

```php
public static function ShopLayout(): array
{
    return [
        'headCells'       => [['cell' => Chat::class . '::head', 'order' => 30]],
        'bodyCells'       => [['cell' => Chat::class . '::widget', 'order' => 30]],
        'scriptProviders' => [['class' => ChatScripts::class, 'order' => 30]],
    ];
}
```

A script provider returns paths under `public/assets` (`js/chat.js`). A path that is not a plain `.js` path inside `public/assets`, or a file that is missing, is logged and left out instead of breaking every shop page. Scripts register their Alpine components on `alpine:init`; no `<script>` blocks or inline code, the CSP blocks them.

| Entry | Domain | Order |
|---|---|---|
| `Consent\Cells\Consent::head` (Umami, cookieless) | Consent | 10 in `headCells` |
| `Consent\Cells\Consent::body` (the visitor's choice, the banner) | Consent | 10 in `bodyCells` |
| `Shipping\Libraries\PickupPointAssets` (pickup point pickers) | Shipping | 10 in `scriptProviders` |

## The admin layout

## The account layout

The account layout is the Account domain's (`IgniterShop\Account\Views\Shop\layout`, named in `Config\Layouts::$account`). A view of another domain extends `config('Layouts')->account`, fills the `content` section and passes `active`, the key of its entry in `Account::$navigation`, so the domain does not import Account. The Account views extend it the same way.

The navigation is a sidebar from the `md` breakpoint up. On a phone the dashboard shows the same entries (including the ones from `Account::$navigation`) as a list of rows with a sign-out button, and every page whose URL is one of the entries gets a "back to My account" link above its content. A page below an entry (an order, a form) shows no such link: give it a link to its parent at the top of its `content`, as the order page does. The phone menu is `Account/Views/Shop/_menu.php`, included from `dashboard.php`: a shop that overrides `dashboard.php` adds `<?= $this->include('IgniterShop\Account\Views\Shop\_menu'); ?>` where the menu should appear. An `Account::$navigation` entry can carry an `icon` (a Tabler icon name, default `point`).

## The admin layout

The admin layout is the Admin domain's: `IgniterShop\Admin\Views\Layouts\admin`, with its sidebar, top bar, toasts and confirmation dialog next to it. An installation points `Config\Layouts::$admin` at it. The sidebar entries come from `AdminMenu()` in each domain's Registrar, see [Admin UI](admin-ui.md). The htmx feedback partial that other domains return (`IgniterShop\Core\Views\Layouts\Admin\_htmx_feedback`) stays in Core, so they need not depend on Admin.
