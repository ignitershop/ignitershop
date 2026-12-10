# Changelog

All notable changes to IgniterShop are documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project will follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html) from its first release.

## [Unreleased]

### Added

- An installation can replace any platform view with CodeIgniter's view overrides (`app/Views/overrides/IgniterShop/...`), for example an order e-mail with the shop's own content. The htmx renderer the platform uses predates them, so `Core\Libraries\View` adds the same lookup; an installation turns it on with a `renderer()` in its `app/Config/Services.php` (see docs/themes.md) ([#30](https://github.com/ignitershop/ignitershop/issues/30)).
- An e-mail when an order moves to `processing`: a template and language keys (`Orders.mail.processing.*`, with an optional `timing` line for when the parcel should leave). It is off until `processing` is added to `Orders::$statusMails` ([#19](https://github.com/ignitershop/ignitershop/issues/19), point 6).
- Order e-mails can show a small picture in each item row of the confirmation (`Orders::$mailItemImages`, `$mailItemImageWidth`) and the steps of the order (received, paid, being prepared, shipped) with the current one highlighted in the confirmation, shipped and invoice e-mails (`Orders::$mailProgress`). Both are off by default. An add-on can add a line to an item row through the new slot `orders.mail.item` ([#19](https://github.com/ignitershop/ignitershop/issues/19), point 5).
- Customer e-mails can end with a signature (language keys `Mail.email.signature.*`, empty means none), and have a help line under the card (`Config\Mail::$emailHelpLine`), a social link (`$emailSocialUrl` with the label `Mail.email.social.label`) and links to the terms, returns and contact pages in the footer (`$emailFooterLinks`; `Mail\Contracts\EmailLinkProviderInterface` and `$linkProviders` for more). All off by default, staff e-mails never get them. A layout that renders `Mail\Views\Email\frame` should pass the new `customer` variable ([#19](https://github.com/ignitershop/ignitershop/issues/19), points 3 and 4).
- E-mails can have the shop's own look: a raster logo in the header (`Config\Mail::$emailLogo`, `$emailLogoWidth`) and the colours and fonts of the frame (`$emailBackgroundColor`, `$emailCardColor`, `$emailBorderColor`, `$emailTextColor`, `$emailMutedColor`, `$emailBarColor`, `$emailButtonTextColor`, `$emailFont`, `$emailHeadingFont`), set in `.env` or a Registrar. With no settings the e-mails render as before ([#19](https://github.com/ignitershop/ignitershop/issues/19), points 1 and 2).
- The order page (also the one in the customer account) shows the steps of the order (received, paid, being prepared, shipped) with the current one highlighted, whether or not `Orders::$mailProgress` is on. That setting stays for the e-mails only; a cancelled order shows no steps ([#39](https://github.com/ignitershop/ignitershop/issues/39)).
- The order page shows a small picture in each item row (the variant's or the product's first image) next to the personalisation, whether or not `Orders::$mailItemImages` is on; that setting stays for the e-mails only. A signed-in customer opening their own order sees it inside the account (account layout, "Orders" active, cards like the other account pages); a guest with a signed link keeps the shop layout ([#39](https://github.com/ignitershop/ignitershop/issues/39)).
- The wishlist of a signed-in customer opens inside the account (`account/wishlist`, with the account navigation), and the "Wishlist" entry of the account navigation points to it. `/wishlist` sends signed-in customers there and stays as it is for guests. `Config\Layouts::$account` names the account layout, so any domain can put a page in the account without depending on Account ([#38](https://github.com/ignitershop/ignitershop/issues/38)).

### Changed

- The default texts of the processing and cancelled e-mails (`Orders.mail.processing.body`, `Orders.mail.cancelled.body`, `Orders.mail.cancelled.bodyPaid`) no longer end with "If you have any questions, just reply to this e-mail.", so with `emailHelpLine` on the e-mail does not say it twice. A shop that wants the line turns on `emailHelpLine` ([#28](https://github.com/ignitershop/ignitershop/issues/28)).
- The home page's main button leads to all products by default, not to whichever category happens to be first, and its URL from Settings › Home page is used without a label too ([#15](https://github.com/ignitershop/ignitershop/issues/15)).

### Removed

- The language key `Shop.search.title` ("Vyhľadávanie"): the search page without a query is now "Všetky produkty" (`Shop.search.all`).

### Fixed

- The sign-in, registration, magic-link and e-mail 2FA forms and the staff validation message take the e-mail label from the platform's `Users.emailLabel` ("E-mailová adresa" in Slovak) instead of Shield's "Emailová adresa". A pack or shop can reword it like any platform text ([#41](https://github.com/ignitershop/ignitershop/issues/41)).
- The browser checks the postal code at checkout again for countries without a pattern of their own: the fallback pattern had an unescaped `-` in a character class, which browsers reject under the `v` flag they compile `pattern` with, so they ignored it. A country pack's `Customers::$postalCodePatterns` must escape a literal `-` in a character class too ([#27](https://github.com/ignitershop/ignitershop/issues/27)).
- The dashboard's revenue chart no longer labels every tick of its axis €0 when there were no sales in the last 30 days: it shows "No sales in the last 30 days.", as the top products card does ([#2](https://github.com/ignitershop/ignitershop/issues/2)).

- The customer account follows the storefront theme: the pages use the core components (`.panel`, `.btn-primary`, `.field-input`, `.check`) and the theme colours instead of fixed greys and reds, the navigation is a card (a scrolling row on phones), the orders are cards with their status and payment status, and sections have a small label (new `.eyebrow`). A destructive button is `.btn-danger`. The dashboard greets by first name and, without one, shows "Môj účet" instead of the e-mail address; its tiles that repeated the navigation are gone ([#32](https://github.com/ignitershop/ignitershop/issues/32)).

- Every e-mail to a customer shows the shop's name at the top: the order, withdrawal, complaint and request e-mails used the seller's company name, which for a sole trader is a person's legal name. The seller's details stay in the footer, and the withdrawal, complaint and request e-mails to the seller keep the company name ([#13](https://github.com/ignitershop/ignitershop/issues/13), [#19](https://github.com/ignitershop/ignitershop/issues/19)).

- The search page without a query lists all the shop's own products, with filters, sorting and pages as a category, so the "all products" links (the home page's "Všetky produkty →" and main button) no longer lead to an empty page asking for two characters. Products only in sections for businesses stay out, as on the home page ([#17](https://github.com/ignitershop/ignitershop/issues/17)).

- The product gallery's photo fills its square frame on wide screens. The link around it was a flex box, so the picture kept the width the image asks for in `sizes` (560px) and a portrait photo left a band on both sides once the frame was wider, for example on a 2K screen ([#7](https://github.com/ignitershop/ignitershop/issues/7)).

## [0.1.0] - 2026-12-09

The first public release.

### Added

- A Composer package for CodeIgniter 4.7 and PHP 8.4: a core (`IgniterShop\Core`: security and global filters, CSP, layouts, error pages, front-end bundles and publishers, helpers, scheduled jobs, `php spark app:init`) and 27 domains under `src/<Name>/`, each discovered by CodeIgniter through its own namespace and always on.
- Storefront: home, category and product pages, search on the database out of the box (full-text search with facets through an engine add-on such as `ignitershop/meilisearch`), cart with abandoned cart reminders, checkout, customer accounts, wishlists, product reviews from verified purchases, customer requests of the types add-ons register with quotes, cookie consent with Google Consent Mode v2, several languages.
- Admin (Tabler): dashboard, command palette, catalogue with variants, stock and price history, catalogue import and export, orders with payments and shipments, invoices and credit notes with PDF and e-invoice XML, returns and complaints, discounts and coupons, tax classes with dated rates, content and legal pages, seller settings, mail provider, audit log, users and roles (Shield).
- Payments: bank transfer and cash on delivery behind a payment driver interface, online gateways through an add-on such as `ignitershop/comgate`. Shipping: methods with price drivers, carriers through an add-on such as `ignitershop/packeta`.
- Product feeds for Google Merchant Center; country packs add their own (the Slovak pack: Heureka).
- Extension points: drivers and providers registered in config, page slots and layout cells, events, and country packs for everything country-specific (tax rates, payment QR codes, days of rest, business identifiers, legal texts, e-invoicing).
- A neutral storefront core stylesheet (Tailwind CSS v4 design tokens and components) that an installation's theme overrides; htmx and Alpine.js (CSP build) without Node.
- Documentation site (MkDocs), unit, database and feature tests against MariaDB, and static analysis (PHPStan, Psalm, Rector, Deptrac).
- A defined public API (docs/public-api.md): contracts, value objects, enums, exceptions, configs, entities and models, drivers, controllers, the implementations registered in config, seeders, the test support and a short list of services are public and covered by the version number; everything else is marked `@internal` and is `final`. `IgniterShop\Testing\PublicApi` lets an add-on test that it uses no internal class.
- Test support for add-ons and country packs (`IgniterShop\Testing`): the test bootstrap that builds a throwaway shop application, the database and admin feature test cases and the cart, order and invoice fixtures, so a package built on IgniterShop runs its tests on its own.
- Shared static analysis configs in `src/Testing` (`phpstan.neon`, `rector.php`, `php-cs-fixer.php`, `psalm_autoload.php`): IgniterShop, the country pack and the add-ons check their code with one set of rules.
- A skeleton application, `ignitershop/skeleton` (its own repository): `composer create-project ignitershop/skeleton myshop`, a database in `.env` and `php spark app:init` give a running shop with storefront and admin in the default theme; docs/quick-start.md describes it. `IgniterShop\Core\Config\BaseLayouts` and `BaseTasks` are the base classes of a shop's `Config\Layouts` and `Config\Tasks`, and `php spark staff:create <email> [--group]` creates a staff account with a one-time password, such as the first superadmin of a new shop (event `staff.created`, audited).
- MIT licence for IgniterShop, the Slovak country pack and the Meilisearch, Comgate and Packeta add-ons; package metadata (keywords, homepage, support links); a requirements page (docs/requirements.md: PHP 8.4 and its extensions, MariaDB 10.6+ or MySQL 8.0.21+); a code of conduct, issue and pull request templates and release steps in CONTRIBUTING.md.
- The installed platform version (`Core\Libraries\PlatformVersion`, from Composer's metadata: the release tag, or `dev` with the short commit for a branch or path install) in the admin's footer and at the start of `php spark app:init`. It is never shown on the storefront or sent in a header.
