# Upgrading from 0.1 to 0.2

This page is for a shop that runs IgniterShop 0.1.0 and moves to 0.2.0. Go through it in order; most steps take a minute. The [CHANGELOG](https://github.com/ignitershop/ignitershop/blob/develop/CHANGELOG.md) has the full detail of every change, and this page links each step to what a shop has to do about it.

A shop that tracks `develop` has already received these changes one by one; it can still use the lists below to check its view overrides and its configuration.

## 1. Before you update

Decide these on the running 0.1.0 shop, before the new code is deployed.

- **Bank transfer needs an IBAN.** `Payments::$bankIban` no longer has a placeholder default (it was `XX00 0000 …`, now empty), and bank transfer is hidden from the cart and the checkout while neither Settings › Company details (the IBAN field) nor `payments.bankIban` in `.env` has an account. Set one first if the shop offers bank transfer. Orders already placed keep their payment instructions.
- **Never-activated accounts will be deleted.** The new daily job `users:prune-inactive` deletes accounts that were never activated and registered more than 7 days ago (staff and accounts with an order are kept). Its first run after the update deletes the ones already older than that. To keep them, set `auth.inactiveAccountDays = 0` in `.env` before deploying; to see how many it would delete, run `php spark users:prune-inactive --dry-run` right after updating (see [step 5](#5-scheduled-jobs)).
- **Staff accounts can no longer order.** A staff member who placed orders with their staff account needs a separate customer account with another e-mail address (see [What shop owners will notice](#11-what-shop-owners-will-notice)).
- **PHP upload limits for complaint photos.** A complaint can now carry up to 5 photos of 10 MB each. Raise `post_max_size` to at least `52M`, keep `upload_max_filesize` at `10M` or more and `max_file_uploads` at `5` or more; a request over `post_max_size` arrives empty and is refused as an expired form. A shop that wants fewer photos sets `returns.photoMaxCount`.

## 2. Update the package

With 0.x versions a caret constraint does not cross a minor version: `^0.1` never installs 0.2. Change the constraint in the shop's `composer.json` and update:

```console
composer require ignitershop/ignitershop:^0.2 --no-update
composer update "ignitershop/*" --with-all-dependencies
```

The country pack and the add-ons (`ignitershop/country-sk`, `ignitershop/meilisearch`, `ignitershop/comgate`, `ignitershop/packeta`) accept 0.2 from their releases that require `^0.2`; the command above updates them together with the platform. A shop that follows `develop` requires `^0.2@dev` (the branch is aliased as `0.2.x-dev`).

## 3. Run the migrations

```console
php spark migrate --all
```

Run it in the same deploy as the code. It adds:

| Domain | Migration | Change |
| --- | --- | --- |
| Returns | `CreateComplaintPhotosTable` | new table `complaint_photos`; copies every existing `complaints.photo_path` into it (safe to run again) |
| Orders | `AddLeadTimeToOrderItems` | new nullable column `order_items.lead_time_days`; existing orders are not rewritten |
| Users | `CreateStaffTwoFactorTable` | new table `auth_staff_2fa` (staff login code counters) |
| Users | `CreateActivationAttemptsTable` | new table `auth_activation_attempts` (tries on an activation code) |

Rolling back `CreateComplaintPhotosTable` keeps only the first photo of each complaint (the files of the others stay on disk, unreferenced).

## 4. Publish the assets and rebuild the CSS

The platform's scripts (`shop-ui.js`, `consent.js`, `admin.js`) and the admin CSS changed, and the storefront uses new utility classes and rules from `resources/css/storefront.css`.

```console
php spark publish
```

copies the new scripts and admin CSS to `public/assets` (`php spark app:init` does the same, and also runs the migrations; it is safe to run again).

Then the storefront CSS:

- **A shop that builds its own `shop.css`** (the usual case, see [Building a shop](building-a-shop.md)) rebuilds it: `composer css:build`, or `vendor/bin/tailwind --minify`.
- **A shop that still uses the prebuilt neutral CSS** must delete `public/assets/css/shop.css` before `php spark publish`: the publisher only copies the prebuilt file when there is none, so an old copy stays otherwise.

Without a rebuild the phone menu button never hides, the checkout's order bar and slim header are unstyled, the "How to pay" box keeps its old layout and the cart page can jump when a method is chosen.

## 5. Scheduled jobs

One new job, registered by the platform's schedule, so a shop whose `app/Config/Tasks.php` extends `IgniterShop\Core\Config\BaseTasks` gets it without a change:

| Command | When | What it does |
| --- | --- | --- |
| `users:prune-inactive [--days N] [--dry-run]` | daily at 03:10 | deletes accounts never activated and registered more than `Auth::$inactiveAccountDays` days ago (default 7), with their identities and groups, so the address can register again; keeps staff and accounts with an order; writes `user.pruned` to the audit log for each |

- `--dry-run` only counts the accounts it would delete.
- `--days N` overrides the setting for one run.
- To turn it off, set `auth.inactiveAccountDays = 0` (or null) in `.env`; the scheduled run then does nothing.

## 6. Configuration

New settings are off or keep today's behaviour unless noted. Every one can be set in `.env` with the usual prefix.

**Defaults that changed**

| Setting | 0.1.0 | 0.2.0 |
| --- | --- | --- |
| `Payments::$bankIban` | placeholder IBAN | empty: bank transfer hidden until set ([step 1](#1-before-you-update)) |
| `Account::$ordersPerPage` | 20 | 10 |
| `Stock::$maxLeadTimeDays` | 365 | 250 working days (a variant above it keeps its value until it is saved) |
| `PrivatePaths::$disallow` (robots.txt) | `admin`, `cart`, `checkout`, `login`, `register`, `auth` | `admin` only; the other private pages send `X-Robots-Tag: noindex` instead |

**New settings**

| Config | Settings | Default |
| --- | --- | --- |
| `Auth` (`auth.`) | `inactiveAccountDays` | 7 (0 or null: off) |
| | `activationMailCooldown`, `activationMailDailyLimit` | 2 minutes, 10 a day per address |
| | `email2FAMailCooldown`, `email2FAMailDailyLimit` | 1 minute, 20 a day per staff member |
| | `email2FAUserMaxAttempts`, `email2FAUserAttemptsWindow` | 15 tries, 1 hour |
| `Orders` | `shipWithinWorkingDays`, `madeToOrderNote` (also under Orders › Settings) | null (no date), empty |
| | `statusMails` may now include `processing` | not included |
| | `mailItemImages`, `mailItemImageWidth`, `mailProgress` | off |
| `Returns` | `photoMaxCount` | 5 |
| `Mail` | `emailLogo`, `emailLogoWidth`, the colour and font settings, `emailHelpLine`, `emailSocialUrl`, `emailFooterLinks` | unset: e-mails look as before |
| `Invoices` | `pdfLogo`, `pdfAccentColor`, `pdfFont`, `pdfFontFiles` and the other `pdf*` settings | follow the e-mail theme |
| `ErrorPages` | colours, fonts, logo, card and button settings | unset: the 404 and 500 pages look almost as before |
| `Shop` | `shareImage`, `homeTitle`, `returnDays` (Settings › Shop) | none, empty, 14 |
| `Admin` | `logoDark` | none |
| `Slots` | `disabled` | none |
| `PrivatePaths` | `paths`, `disallow` | see [Configuration](configuration.md) |

The 0.2 invoice PDF looks different from the first PDF rendered after the update (new header, theme colours, page numbers); PDFs already stored are not re-rendered.

## 7. Registrar

The shop's `app/Config/Registrar.php` can now change a few plain platform defaults, listed in `IgniterShop\Core\Config\Registrar::SHOP_MAY_CHANGE`: `Exceptions::$errorViewPath`, `Session::$savePath` and the `Email` keys `mailType`, `fromEmail`, `protocol`, `SMTPHost`, `SMTPPort`, `SMTPKeepAlive`, `SMTPCrypto`. In 0.1.0 such a value from the shop was silently dropped; now the shop's value wins.

- If the shop's Registrar already returns one of those keys, check that the value is the one you want, as it now takes effect.
- The platform calls the shop's Registrar method once more to read its keys, so that method must have no side effects.
- Everything else (`Security`, `Cookie`, the CSP, the filters) stays the platform's. See [Configuration](configuration.md).

A package or the shop can add private paths with a `PrivatePaths()` Registrar method instead of overriding `SeoController` (`SeoController::DISALLOWED_PATHS` is deprecated and no longer read).

## 8. View overrides

An override is a copy: compare each of yours with the new original (see [Themes](themes.md#overriding-a-view)). An override not listed here keeps working. From 0.2.0 an installation can also override views with CodeIgniter's `app/Views/overrides/IgniterShop/...` once it adds the `renderer()` service shown in [Themes](themes.md).

**Breaks or loses a feature until copied**

| View | What to take over |
| --- | --- |
| `Shop\Views\Shop\_header` | drop the `if ($canAdmin)` admin link (staff get it through `accountLinks`); `x-bind:data-menu-button-state="menuButtonState"` on `<header>`; wrap the `_mobile_menu` include in `if (! ($checkout ?? false))`; the slim checkout bar (`$checkout`, `$helpUrl`) |
| `Shop\Views\Shop\_mobile_menu` | render `accountLinks` only; the new button markup (visible word) with `data-menu-button` |
| `Layouts/shop` | call the header cell with `['categoryId' => $menuCategoryId ?? null]` |
| `Shop\Views\Shop\_card`, `_category_results`, `_search_results` | the new `sizes` per context; the accessible name of the card button (`Shop.card.addNamed` and `open` are gone) |
| `Shop\Views\Shop\home`, `_picture` | hero slides after the first use `data-src` / `data-srcset` (`deferred`); the band markup (`x-data="marquee"`, `bandRepeats()`); the dot is a `.hero-dot-bar` inside `.hero-dot` |
| `Shop\Views\Shop\category` | pass the count to `Shop.category.productsCount` (now an ICU plural) |
| `Wishlist\Views\Shop\_header_link` | the name built in the view (`Wishlist.header.count` is gone) |
| Category links in any view | `url_to('shop-category', $slug)` becomes `IgniterShop\Shop\Libraries\CategoryUrl::for($category)` (category URLs are now full paths; old ones redirect) |
| `Cart\Views\Shop\_steps` | rebuilt: takes `$step` (number or `'done'`) and an optional `$payment` |
| `Cart\Views\Shop\_cart` | ids `cart-shipping-choice` and `cart-payment-choice` on the two forms |
| `Checkout\Views\Shop\index` | the order bar (new partials `_items`, `_bar_total`) and the `$message` / `$error` flash paragraphs |
| `Checkout\Views\Shop\_summary` | `id="<?= esc($id ?? 'checkout-totals', 'attr') ?>"` on the totals; the "Free" shipping cell |
| `Checkout\Views\Shop\_coupon` | behind the "Have a coupon code?" link; out-of-band swaps of `#checkout-bar-total` and `#checkout-bar-totals` |
| Cart, checkout and returns choice cards | drop `sr-only` from the radio, which must be a direct child of `.choice-card` |
| `Consent\Views\Shop\_body`, `_form`, `settings` | new variables `offer` and `intro`; an old `_body` shows the raw key `Consent.banner.text`, an old `_form` lists no categories |
| `Account\Views\Shop\dashboard` | include `IgniterShop\Account\Views\Shop\_menu` where the phone menu should appear |
| `Account\Views\Shop\_orders_table` | the new row classes (stacked on phones) |
| `Orders\Views\Shop\_page` | include `_next_steps` (with `$nextSteps`) and `_steps` when `$justPlaced` |
| `Orders\Views\Admin\settings` | the two "What happens next" fields |
| `Orders\Views\Admin\show` | the `data-payment-instructions` block |
| `Orders\Views\Admin\_shipment` | the `data-shipment-manual-hint` branch and the `sent` variable |
| `Returns\Views\Shop\complaint_form` | `name="photo[]"` with `multiple` (the view gets `$photoMaxCount`) |
| `Returns\Views\Admin\complaints\show` | loop over `$photos` instead of `$complaint->hasPhoto()` |
| `Pages\Views\Shop\page` | read the title from `$meta->title` (else it keeps the old title without the shop name) |
| `Admin\Views\Layouts\_toasts` | `'info' => 'info-circle'` in `$adminToasts`; `admin` and `_toasts` for the new toast position |

**Keeps working, copy for the new look**

`Orders\Views\Shop\_payment_instructions` (copy buttons), `Orders\Views\Email\confirmation`, `Orders\Views\Shop\_summary` ("Free" shipping), `Invoices\Views\Pdf\document` (new layout; theme keys `button` and `card` are deprecated aliases of `accent` and `panel`), `Core\Views\errors\html\_page` (card, `aria-hidden` status code without opacity), `Returns\Views\Shop\_order` (new `shipped` variable), `Returns\Views\Shop\withdrawal_form`, `Shop\Views\Shop\_menu_item` (`active` flag), `Mail\Views\Email\frame` (pass `customer`).

## 9. Language keys

**Removed** (an override that sets them can drop them):

- `Shop.search.title`: the search page without a query uses `Shop.search.all`.
- `Consent.banner.text`: replaced by `textAnalytics`, `textMarketing` and `textBoth`.
- `Shop.card.addNamed`, `Shop.card.open`, `Wishlist.header.count`: the names are built in the views.

**Deprecated, still present:** `Cart.coupon.placeholder`, `Cart.steps.delivery`.

**Changed meaning:** `Shop.category.productsCount` is an ICU plural that takes the count; many Slovak and English values now use ICU plurals and gender-neutral wording, without a key renamed. A shop that overrides language files should compare them with the new values. A third locale needs the new keys too, at least `Cart.steps.checkout`, `confirmation`, `done` and `todo`. A custom payment driver that reuses `Payments.bankTransfer.instructions` passes `due_days` as a number.

## 10. PHP code

Only code that calls these needs a change:

| Was (0.1.0) | Now (0.2.0) |
| --- | --- |
| `OrderModel::quickFilter($builder, $name, $bankTransferMethods)` | a required fourth argument, the prepaid method codes: `(new PaymentService())->prepaymentCodes()` |
| `OrderModel::toShip($builder, $bankTransferMethods)` | `toShip($builder, $prepaidMethods)`: prepaid method codes instead of bank transfer ones; `toProcess()` is new |
| `ComplaintService::submit(…, ?string $photo, …)` | fifth argument is a `list<string>` of files: pass `[$file]` or `[]` |
| `CategoryPageBuilder::url($slug, …)` | takes the category path |
| `url_to('shop-category', $slug)` | `CategoryUrl::for($category, ?$locale)` |

Optional new arguments, nothing to change: `OrderActions::for(…, bool $prepaid = false)`, `PageView::documentTitle(?$shopName)`, `SiteJsonLd::blocks()`, `ProductJsonLd::data()` / `encode()`, `OrderNextSteps::forOrder()`.

**Deprecated:** `Complaint::hasPhoto()` and `complaints.photo_path` (use `ComplaintPhotoModel::forComplaint()`), `SeoController::DISALLOWED_PATHS`.

**Payment drivers:** `isConfigured()` moved from `OnlinePaymentDriverInterface` to the new `ConfigurablePaymentDriverInterface`, which the online interface extends; an online driver needs no change, and `PaymentService` now hides any configurable driver that is not configured.

**Tests:** `IgniterShop\Testing\Payments\BankAccount` puts the shop's bank account in a test; an installation that runs the platform's tests against its own `app/` sets `payments.bankIban` there.

**Commands:** `catalog:import` and `catalog:export` resolve a relative path from the project root, not from `public/`; a script that used `../catalog/shop.json` must drop the `../`.

## 11. What shop owners will notice

- **Staff accounts are staff only.** Staff are sent from the customer account to the new `admin/profile` (My profile: password change, latest sign-ins) and from the checkout back to the cart; a staff login no longer merges a guest cart or wishlist. A staff member who wants to shop uses a customer account with another e-mail address.
- **Remember-me** is offered only to activated accounts.
- **A login link for an unactivated account** activates it and asks for a new password.
- **Staff login codes** are limited per login; after too many wrong codes the password is asked again (audit `user.twoFactorLocked`).
- **Guests can create an account from the order page.** The page offers "Create an account" while the order's e-mail has none; turn `Auth.allowRegistration` or `Auth.allowMagicLinkLogins` off to hide it.
- **Admin orders:** "To process" and "To ship" leave out prepaid orders until they are paid; "Mark as paid" is the primary action of an unpaid prepaid order; flash messages are toasts in the top right corner.
- **Storefront:** category URLs are full paths (old ones redirect with 301; update links saved in Settings to subcategories), the checkout has an order bar and a slim header on phones, the only shipping or payment method is preselected, the coupon field is behind a link, the order page shows the order steps and "What happens next", and the consent banner asks only about the tools that are set up.
- **CMS page titles** end with "| Shop name" unless the page has its own meta title.
- **robots.txt** forbids only `admin`; private pages are kept out of search results by a `noindex` header.
- **Invoices** rendered from now on use the new PDF layout.

## 12. After the update

- `php spark users:prune-inactive --dry-run` shows what the first scheduled run will delete.
- Place a test order with bank transfer and check that the IBAN appears.
- Open the shop on a phone: the menu button, the checkout bar and the order page should look right; if not, the CSS was not rebuilt.
- Sign in as staff: the code mail arrives, and `admin/profile` opens.
