# IgniterShop

IgniterShop is an e-commerce platform for [CodeIgniter 4](https://codeigniter.com/). It is a Composer package, `ignitershop/ignitershop`, that a CodeIgniter application requires and builds a shop on: catalogue, cart, checkout, orders, invoices, payments, shipping, customer accounts and an admin.

The storefront is server-rendered and fast. It uses htmx for page navigation and in-page updates, Alpine.js (CSP build) for small components and Tailwind CSS for the look. The admin uses Tabler. Node is not needed: front-end libraries come as checksum-verified Composer packages.

!!! note "Status"
    IgniterShop was developed inside its first installation, a shop in production. It has no release yet and is not on Packagist: a shop requires it from its Git repository, see [Building a shop](building-a-shop.md).

## What is in the package

| Part | Where | What it does |
|---|---|---|
| Core | `src/Core/` (`IgniterShop\Core\`) | Wiring every shop needs: base controller, security and global filters, CSP, layouts and error pages, front-end bundles and publishers, helpers, `app:init`, scheduled jobs |
| Domains | `src/<Name>/` (`IgniterShop\<Name>\`) | Self-contained features with their own routes, migrations, views, language files and admin screens |
| Storefront core styles | `resources/css/storefront.css` | Neutral design tokens and components; an installation's theme overrides the tokens |
| Assets | `public/assets/` | The platform's own scripts and styles, published into the installation's `public/assets` |
| Tests | `tests/` | Unit, database and feature tests of the core and every domain |

## Domains

| Domain | Purpose |
|---|---|
| Account | Customer account: profile, addresses, order history, GDPR export and account deletion |
| Admin | Admin area: dashboard, navigation, command palette |
| Audit | Audit log of staff actions |
| Cart | Shopping cart: items, shipping and payment choice, totals, abandoned cart reminders |
| Catalog | Products, variants, options, categories, images, documents, stock, price history (EU Omnibus), import and export |
| Checkout | Checkout: customer details, terms and placing the order |
| Consent | Cookie consent, Google Consent Mode v2 and measuring tools |
| Customers | Customers (guests and registered), addresses, GDPR consent |
| Discounts | Automatic discounts and coupon codes |
| Feeds | Product feeds (Google Merchant Center; more from country packs) |
| Inquiries | Customer requests of the types packages register, quotes and their way into the cart |
| Invoices | Invoices and credit notes: numbering, PDF, e-invoice XML, e-mail |
| Languages | Shop languages and missing translations |
| Mail | Outgoing e-mail provider, chosen and tested in the admin |
| Media | Stored files with safe serving and previews |
| Orders | Orders: numbering, snapshots, status, payments, shipments, e-mails |
| Pages | Content and legal pages, versioned terms, footer |
| Payments | Payment methods and drivers (bank transfer, cash on delivery) |
| Returns | Online withdrawal from the contract and complaints |
| Reviews | Product reviews from verified purchases |
| Search | Storefront search on the database, the search engine contract and indexing (an engine comes as an add-on) |
| Settings | Seller details, address, bank account |
| Shipping | Shipping methods and price drivers |
| Shop | Storefront: home, category and product pages, theme switches |
| Tax | VAT classes with dated rates |
| Users | Accounts, login and roles (CodeIgniter Shield) |
| Wishlist | Wishlists and offers to customers who saved a product |

What belongs to one country, such as its tax rates, legal texts or the Slovak pack's KROS Fakturácia integration, comes with a [country pack](country-packs.md), not with the platform. An integration with one provider, such as the Comgate payment gateway, the Packeta carrier or the Meilisearch search engine, is an [add-on](add-ons.md).

## Where to read next

- [Quick start](quick-start.md): a running shop from the skeleton, `composer create-project ignitershop/skeleton`.
- [Architecture](architecture.md): how the core, the domains and an installation fit together.
- [Building a shop](building-a-shop.md): a new installation step by step.
- [Themes](themes.md): how a shop gets its own look.
- [Domain model](domain-model.md): the entities and their rules (money, VAT, orders).
- Reference: [every config setting](configuration.md), [every extension point](extension-points.md) and [every event](events.md).
- [Roadmap](roadmap.md): what is covered, what is missing compared with LunarPHP and others, and the priorities.
- Domain pages in the navigation: what each domain does, its configuration and extension points.
