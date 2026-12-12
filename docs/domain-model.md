# Domain model

This is the v1 model of the shop. It was distilled from Lunar (Laravel), Sylius (Symfony) and Vendure, then cut down to what a small shop needs. Each section names the domain that owns the tables.

## Conventions

- **Money** is an `INT UNSIGNED` number of minor units (cents) of the shop's currency. Never use floats.
- **Prices are stored gross (VAT included)**, because consumers in the EU see gross prices.
  - VAT is derived per line: `vat = round(gross * rate / (100 + rate))`. Store the result on order lines.
  - Rounding is per line, never on the total.
- **Currency**: one per shop, `IgniterShop\Core\Config\Currency` (`.env`: `currency.code`, optional `currency.symbol`), EUR unless the installation sets another, two minor digits. Each order stores the code it was placed in (`orders.currency`); invoices, feeds, JSON-LD, payment QR codes, payment gateways and carriers use it. `format_money()` formats in the page's locale (separators and symbol position from CLDR, integer arithmetic). No currencies table and no prices per currency yet ([Roadmap](roadmap.md)).
- **Translations**: translatable text lives in `<table>_translations` (`<entity>_id`, `locale`, …), using michalsn/codeigniter-translatable. The locales are the installation's (`App::$defaultLocale`, `App::$supportedLocales`); see [Languages](languages.md).
- **Public ids**: carts and orders get a ULID (`public_id`) for URLs. The auto-increment `id` is internal only.
- **Snapshots**: once an order is placed it never reads live catalog data. Names, SKUs, prices, VAT rates and addresses are copied onto it.
- **VAT payer or not**: one switch, the seller's VAT id (`setting('Seller.vatId')`), read through `IgniterShop\Settings\Services\VatMode::isVatPayer()`. A non-payer charges no VAT: prices are final and totals do not change, but carts and orders carry no VAT (`total_vat` 0, empty breakdown, line rate null) and show a "the seller is not a VAT payer" note instead. Orders (`seller_vat_payer`) and invoices store the mode they were made in.

## Catalog (domain `Catalog`)

| Table | Key columns |
|---|---|
| `products` | id, status (`draft`/`active`/`archived`), tax_class_id → tax_classes, is_made_to_measure, position, timestamps, deleted_at |
| `product_translations` | product_id, locale, name, slug (unique per locale), short_description, description, specs (parameters, one `Name: value` per line), meta_title, meta_description |
| `product_variants` | id, product_id, sku (unique), gtin (EAN, check digit validated, nullable), price_gross, compare_at_price_gross (nullable), stock_on_hand, track_stock, allow_backorder, weight_g, is_default, position, timestamps, deleted_at |
| `options` + `option_translations` | e.g. Size, Colour |
| `option_values` + `option_value_translations` | e.g. M, Red |
| `variant_option_values` | variant_id, option_value_id |
| `categories` + `category_translations` | tree via `parent_id` (cycle-safe moves), slug and name per locale |
| `product_categories` | product_id, category_id, position |
| `product_images` | product_id, variant_id (nullable), path, alt, position |
| `price_history` | variant_id, price_gross, valid_from |
| `product_variant_price_tiers` | variant_id → product_variants (cascade), min_quantity, price_gross; unique(variant_id, min_quantity) |

- **The variant is what a customer buys.** A simple product has exactly one default variant.
- Options generate variants. Attributes that only describe a product are deferred.
- **Quantity prices.** A variant may have up to `PriceTiers::MAX_TIERS` (10) tiers: from `min_quantity` (2 or more) pieces the price per piece is the tier's `price_gross`. The highest tier reached by the cart quantity applies (`PriceTiers::unitPrice`); below the first tier the variant's own price does. Tiers are a list price for larger orders, not a discount, so they write no price history and show no Omnibus line.
- **Omnibus (EU 2019/2161).** Every change to a variant's `price_gross` writes a `price_history` row. A discount shows the lowest price from the 30 days before it.

## Tax (domain `Tax`)

| Table | Key columns |
|---|---|
| `tax_classes` | id, code (`standard`, `reduced`, `super_reduced`), name (lang key, or a plain name for a class made in the admin), rate DECIMAL(5,2), valid_from, valid_to (nullable) |
| `tax_class_translations` | id, code, locale, name: names typed in the admin per language; UNIQUE (code, locale) |

- The rates are not the platform's: the platform's install seeder (`Install::$seeders['tax']`, `TaxClassSeeder`) creates one `standard` class at 0 %, and an installation or a [country pack](country-packs.md) registers its own seeder under that key with its country's classes and rates (the Slovak pack, for example, seeds `standard`, `reduced` and `super_reduced`).
- Rates are dated, so a future rate change can be scheduled. The rate in force on the order date is copied onto order lines.
- A rate that is or was in force is never edited: a change closes its period and opens a new row. The admin manages classes and rates at `admin/tax-classes`; see [tax.md](tax.md).
- OSS and tax zones for other EU countries are deferred.

## Customers (domain `Customers`)

| Table | Key columns |
|---|---|
| `customers` | id, user_id (nullable → Shield `users`), email, first_name, last_name, phone, company_name, company_id, tax_id, vat_id, marketing_consent_at (nullable), anonymised_at (nullable), timestamps, deleted_at |
| `customer_addresses` | customer_id, type (`billing`/`shipping`), name, company, street, city, zip, country_code, phone, is_default |

- A guest is a customer without a user. Login lives in the Users domain (Shield). A customer is the person who buys.
- GDPR: marketing consent is separate, unticked by default and timestamped. A customer can be anonymised, while their invoices are kept for the statutory period.
  - `CustomerService::anonymise()` keeps the row and its id. It replaces the e-mail with a placeholder, clears the other personal fields, deletes saved addresses (orders keep their own snapshot) and sets `anonymised_at`. An anonymised row is never reused or relinked.
- A customer is linked to a Shield user on login, but only when the user has verified the same e-mail. One e-mail can belong to only one non-deleted customer. This is enforced in the service, not by a unique index, because soft-deleted rows must not block the e-mail. Checkout must guard against two simultaneous orders creating duplicates.

## Shipping (domain `Shipping`) and Payments (domain `Payments`; the `payments` table is created by `Orders`)

| Table | Key columns |
|---|---|
| `shipping_methods` | id, code (unique), driver (code), price_gross, free_from_gross (nullable), config JSON, is_active, position + translations (name, description) |
| `payment_methods` | id, code (unique), driver (code), fee_gross, config JSON, is_active, position + translations |
| `shipments` | id, order_id (unique), carrier, shipping_method_code, carrier_shipment_id, tracking_number, tracking_url, status (normalised), raw_status_code, raw_status_text, status_at, is_final, synced_at, cod_gross, value_gross, weight_g, label_available, label_printed_at, meta JSON, created_by, timestamps |
| `payments` | id, order_id, payment_method_code, type (`payment`/`refund`), parent_id, amount, status (`pending`/`authorized`/`paid`/`failed`/`cancelled`/`refunded`), provider_reference, payload JSON, timestamps |

- **Drivers** are classes behind an interface, registered by code (`Config\Shipping::$drivers`, `Config\Payments::$drivers`); the `driver` column stores the code, never the class name.
  - Shipping: `flat_rate`, `pickup`; carrier [add-ons](add-ons.md) add theirs (`packeta_pickup`, `packeta_home`). A shipping driver returns the options and price for a cart and names its carrier (`CarrierDriverInterface`); carriers create shipments, labels and statuses ([shipping-carriers.md](shipping-carriers.md)).
  - Payments: `bank_transfer`, `cash_on_delivery`; gateway [add-ons](add-ons.md) add theirs (`comgate`). A payment driver can `start`, `handleWebhook` and `refund`.
- Payment status is tracked separately from order status.

## Cart (domain `Cart`) and Checkout (domain `Checkout`)

| Table | Key columns |
|---|---|
| `carts` | id, public_id (ULID, stored in a cookie), customer_id (nullable), user_id (nullable), email, locale, marketing_consent_at, coupon_code, shipping_method_code, payment_method_code, shipping_address JSON, billing_address JSON, order_id (nullable), reminder_sent_at, reminder_count, timestamps |
| `cart_reminder_optouts` | id, email_hash (SHA-256 of the normalised address, unique), timestamps; see [cart-reminders.md](cart-reminders.md) |
| `cart_items` | id, cart_id, variant_id, quantity, timestamps; unique(cart_id, variant_id) |

- Cart items store **no prices**. Totals are recomputed every time by `CartCalculator`, in a fixed pipeline: lines, then shipping, then payment fee, then discounts, then VAT, then total. The result is a DTO.
- When the seller is not a VAT payer the VAT step is skipped: `totalVat` is 0, the breakdown is empty and every line has a null rate and zero VAT. Every amount stays the same.
- VAT on shipping and the payment fee follows the goods: the amount is split across the cart's VAT rates in proportion to the gross value of the lines at each rate (largest remainder, so the breakdown adds up to the total exactly). With one rate in the cart this is simply that rate. Ancillary costs usually follow the VAT treatment of the goods in the EU, but national practice differs; **confirm it with the shop's accountant**. A discount counts at the rates of the lines it was taken off.
- When a guest logs in, their cart is merged into the user's cart. Carts with no order are pruned after 90 days by `php spark cart:prune`, scheduled daily in `app/Config/Tasks.php`.
- Stock is validated when an item is added and again at checkout.
- A line's unit price comes from the variant's quantity tiers at the line's quantity; the line also carries the base price and the next tier, so the cart can say "at 100 pcs only 0.85 / pc" (formatted in the shop's currency).

## Orders (domain `Orders`)

| Table | Key columns |
|---|---|
| `orders` | id, public_id (ULID), number (unique, e.g. `2026000123`), customer_id, user_id (nullable), email, phone, status, payment_status, locale, subtotal_gross, discount_gross, discounts JSON, shipping_gross, payment_fee_gross, total_gross, total_vat, vat_breakdown JSON, seller_vat_payer, billing_address JSON, shipping_address JSON, shipping_method_code + shipping_method_name, tracking_number, tracking_url, payment_method_code + payment_method_name, coupon_code, note, terms_version, terms_accepted_at, ip_address, placed_at, timestamps |
| `order_items` | id, order_id, variant_id (nullable, ON DELETE SET NULL), sku, name, variant_label, personalization (e.g. a text to print, verbatim), unit_price_gross, quantity, vat_rate (null when the seller was not a VAT payer), line_total_gross, line_vat, discount_gross, stock_deducted, is_made_to_measure (snapshot; excluded from withdrawal), lead_time_days (nullable snapshot of a made-to-order line's lead time; sets the dispatch date of the order page) |
| `order_status_history` | order_id, field (`status`/`payment_status`), from_status, to_status, note, user_id (nullable), created_at |
| `sequences` | name, year, last_value; incremented in a transaction with `SELECT … FOR UPDATE` |

- Statuses: `pending`, then `processing`, then `shipped`, then `completed`; `cancelled` is also possible. Allowed transitions are validated in one `OrderStatus` service, and every change writes history.
- When an order is placed, stock is decremented with a guarded update (`… SET stock_on_hand = stock_on_hand - ? WHERE id = ? AND stock_on_hand >= ?`) in the same transaction. Cancelling an order puts the stock back.
- Placing an order (`OrderPlacementService`) allocates the number first: the locked `sequences` row makes concurrent placements, and their customer lookups, wait in line. Totals are recomputed with `CartCalculator`; the first `payments` row (pending) keeps what the payment driver returned. `order.placed` fires after the commit.
- Payment status (`pending`, `paid`, `failed`, `refunded`) changes through the same `OrderStatus` service and is written to the history with `field = payment_status`. Events: `order.statusChanged`, `order.paymentStatusChanged`.
- `stock_deducted` marks the lines whose stock was taken, so cancelling returns exactly that, once.
- Customers see an order through a signed URL (guests) or while signed in as its owner; the ULID alone shows nothing.
- Order e-mails (confirmation, processing (off by default), shipped, cancelled, and the new-link mail) go through the queue (codeigniter4/queue, job `order-mail`, queue `emails`): `php spark queue:work emails`.

## Returns (domain `Returns`)

| Table | Key columns |
|---|---|
| `withdrawals` | id, public_id (ULID), order_id (RESTRICT), status (`received`/`goods_received`/`refunded`/`rejected`), items JSON (order_item_id, sku, name, variant_label, quantity, unit_price_gross), reason, iban_encrypted (CI4 Encryption, base64), name, email, locale, ip_address, submitted_at, resolution, status_changed_at, timestamps |
| `complaints` | id, public_id (ULID), number (unique, `R2026000001`, sequence `complaints`), order_id (RESTRICT), order_item_id (SET NULL) + sku, item_name, variant_label, description, desired_resolution (`repair`/`replacement`/`discount`/`refund`), photo_path (legacy: the first photo, kept for rollback; read `complaint_photos`), status (`received`/`in_progress`/`resolved`/`rejected`), resolution, name, email, locale, ip_address, submitted_at, due_at (+ `Returns::$complaintDays`), resolved_at, status_changed_at, timestamps |
| `complaint_photos` | id, complaint_id (CASCADE), path (relative to `Returns::$photoPath`, served only through the admin controller), position, timestamps |

- The withdrawal period is `Returns::$withdrawalDays` (14) from the completed date in the order history, else from the shipped date + `Returns::$deliveryBufferDays` (5); before shipping it is open. A deadline on a day of rest moves to the next working day of the shop's calendar (`service('workingDayCalendar')`, see [Working days](working-days.md)). Made-to-measure lines and pieces already in a non-rejected withdrawal cannot be withdrawn.
- A resolved or rejected complaint, and a rejected withdrawal, need a text for the customer. Every status change e-mails the customer and fires `withdrawal.statusChanged` / `complaint.statusChanged` (audit log).
- E-mails go through the queue (job `returns-mail`, queue `emails`).

## Invoices (domain `Invoices`)

| Table | Key columns |
|---|---|
| `invoices` | id, order_id, number (own unbroken sequence), type (`invoice`/`credit_note`), references_invoice_id, issued_at, taxable_supply_date, data JSON snapshot, pdf_path |

- An issued invoice is never edited. A refund is a credit note (dobropis) that references it.
- Open questions for the accountant: eKasa for cash on delivery and card payments, B2B e-invoicing from 2027, retention period.

## Discounts (domain `Discounts`)

| Table | Key columns |
|---|---|
| `discounts` | id, code (unique, upper case, null = automatic), type (`percentage`/`fixed_amount`/`free_shipping`), value (basis points or cents), scope (`order`/`categories`/`products`), min_goods_gross, starts_at, ends_at, usage_limit, usage_limit_per_customer, used_count, first_order_only, logged_in_only, is_active + translations (name) |
| `discount_categories`, `discount_products` | discount_id, category_id / product_id |
| `discount_usages` | discount_id, order_id, code, amount_gross, shipping_gross, released_at |

- A discount is taken off single lines (largest remainder, never below zero) and counts at their VAT rates; free shipping sets the shipping price to 0. Orders keep a snapshot (`orders.discounts`, `order_items.discount_gross`). See [discounts.md](discounts.md).

## Deferred

These are out of scope for v1:

- customer groups and price lists, multi-currency, tax zones / OSS
- tiered pricing, a generic attribute (EAV) system, brands
- multiple warehouses, stock reservations and a movement ledger
- an automatic promotion rules engine, product associations
- partial shipments, a full RMA workflow (labels, restocking)
