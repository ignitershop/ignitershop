# Roadmap

What IgniterShop covers today, what it lacks compared with other open-source shop platforms, and in which order to fill the gaps. Things that only one shop needs (its launch, its legal texts, its accounts) belong to that shop's own documentation, not here.

Status on 2026-11-29.

## Compared with other open-source platforms

[LunarPHP](https://lunarphp.com) (Laravel) is the closest relative: a modern, developer-first e-commerce package with an admin panel (Filament). [Bagisto](https://bagisto.com) (Laravel) and [Sylius](https://sylius.com) (Symfony) are larger, with storefronts and many extensions. The table compares capabilities as their documentation describes them; ✅ built in, 🟡 partial, ❌ missing, ➖ not in their core.

| Capability | IgniterShop | LunarPHP |
|---|---|---|
| Products, variants, options | ✅ | ✅ |
| Typed, filterable attributes and product types | 🟡 options and free-text parameters | ✅ |
| Categories (tree) | ✅ | ✅ collections |
| Brands / manufacturers | ❌ (the seller is the manufacturer) | ✅ |
| Related, cross-sell, up-sell products | ❌ | ✅ associations |
| Images, documents, video | ✅ | ✅ |
| Stock, made to order, backorders | ✅ | ✅ |
| Quantity prices | ✅ | ✅ |
| Customer groups and group prices | ❌ (business sections show net prices) | ✅ |
| Multi-currency | 🟡 one currency per shop, configurable | ✅ |
| Multi-language content | ✅ per locale, admin language tabs | ✅ |
| Localised URLs (`/en/…`), language switcher | ✅ default language unprefixed, others under their code | ➖ storefront is yours |
| Channels / several stores in one install | ❌ | ✅ |
| Tax classes | ✅ dated rates | ✅ |
| Tax zones, EU OSS (VAT by destination) | ❌ | ✅ zones |
| Cart, checkout | ✅ server-rendered storefront | 🟡 backend, storefront is yours |
| Discounts and coupons | ✅ percent, amount, free shipping | ✅ plus buy X get Y |
| Payment drivers | ✅ bank transfer, cash on delivery, Comgate (add-on) | ✅ Stripe, PayPal, Opayo |
| Shipping methods and carriers | ✅ flat rate, pickup, Packeta (add-on) | ✅ shipping tables (add-on) |
| Orders, statuses, timeline | ✅ | ✅ |
| Invoices, credit notes, e-invoice XML, PAY by square | ✅ | 🟡 order PDF |
| Accounting sync | ✅ KROS | ➖ |
| Full-text search and facets | ✅ database by default, Meilisearch add-on | ✅ Scout (Algolia, Meilisearch) |
| Admin panel | ✅ own (Tabler, htmx), roles, audit, command palette | ✅ Filament |
| Product feeds (Google; Heureka in the Slovak pack) | ✅ | ➖ |
| Reviews | ✅ verified purchases | ➖ |
| Wishlist and offers | ✅ | ➖ |
| Abandoned cart e-mails | ✅ | ➖ |
| Quotes and request types of add-ons | ✅ | ➖ |
| EU consumer law: online withdrawal, complaints, GPSR, Omnibus price history, cookie consent | ✅ | ➖ |
| Catalogue import and export with images | ✅ JSON, CSV | ➖ |
| REST / GraphQL API, outgoing webhooks | ❌ (internal events only) | 🟡 headless by design, no public API |
| Themes | ✅ tokens and theme switches | ➖ |
| Installer / setup wizard | 🟡 `app:init` with base data | ✅ install command |
| Newsletter, back-in-stock alerts, gift cards | ❌ | ➖ |
| Subscriptions, digital goods, bundles, marketplace, POS | ❌ | ➖ (Bagisto and Sylius: extensions) |

**Where IgniterShop is ahead:** a complete, fast storefront out of the box, EU consumer-law compliance, invoicing and accounting, marketing features (feeds, reviews, wishlists, reminders) and a strict security baseline (CSP, signed links, 2FA for staff).

**Where it is behind:** selling across currencies, countries and channels, customer groups, product relations and typed attributes, international payment gateways, and an API for integrations.

## Priorities

### 1. A platform for more than one shop and one country

- **Currencies:** ~~a currency per shop~~ (done: `currency.code`, stored on every order); next, several currencies with prices or rates per currency.
- **Tax zones and EU OSS:** VAT rates by destination country, supplied per country by the [country packs](country-packs.md).
- **More country packs:** ~~the country specifics behind interfaces, the Slovak pack as the reference~~ (done); the Heureka feed driver and the Slovak Google domain moved into the Slovak pack (done); next, packs for other countries.
- **Localised URLs:** ~~`/en/…` prefixes, a language switcher, hreflang and sitemap entries per locale~~ (done).
- **Payment drivers:** Stripe first (most installations will want it), then GoPay and PayPal, all behind `OnlinePaymentDriverInterface`.
- **Shipping:** rates by weight and zone; carriers DPD, GLS, SPS and the national posts behind `CarrierDriverInterface`.

### 2. Catalogue depth

- **Customer groups** with group prices and visibility (B2B without separate sections).
- **Product associations:** related, cross-sell and up-sell, shown on the product page and in the cart.
- **Brands and manufacturers** as an entity, also feeding the GPSR manufacturer details per product.
- **Typed attributes** (number, choice, boolean) that drive category filters and comparisons, next to today's free-text parameters.
- **Back-in-stock notifications** (the admin low-stock alert exists).

### 3. Integration and growth

- **REST API** (catalogue, stock, orders) with tokens and rate limits, plus **outgoing webhooks** for order and stock events.
- **Newsletter** with double opt-in, or connectors to e-mail marketing services.
- **Gift cards and store credit**, and **buy X get Y** discounts.
- **Reports:** sales by product, category and period, with CSV export.
- **More accounting connectors** behind the KROS interface (Pohoda, Money S3).
- **Setup wizard** in the browser for a new installation (seller, currency, country, first admin).

### 4. Later, as extensions

Subscriptions, digital downloads, bundles, multi-vendor marketplace, point of sale, several warehouses, several stores in one installation.

### Platform engineering

- ~~A standalone test harness, so the package's tests run without an installation~~ (done: `composer test` in the package).
- Its own repository, a licence, Packagist, semantic versions and an upgrade guide.
- The documentation site on ignitershop.com and an example installation.
- ~~Theme view overrides (a theme replacing a whole view, not only tokens)~~ (done: CodeIgniter's `app/Views/overrides`, see [Themes](themes.md#overriding-a-view)).
- A browser smoke test in CI and a monthly check of the pinned front-end libraries.
- A retention job that anonymises old guest data (GDPR).
