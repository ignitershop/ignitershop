# Order management in the admin

What staff can do with orders under `admin/orders` (domain `IgniterShop\Orders`, permission `orders.manage`), beyond changing the status and payment status.

## Order list

- **Filters** apply as you type or pick (htmx, `hx-target="#orders-table"`, URL pushed); the controller answers an htmx request with the table only and anything else with the full page. Paging loads the table the same way. The search matches every word against the order number (prefix), the e-mail, or the customer's first name, last name or company, like the admin's global search.
- **Quick filters** above the list: All, To process (pending orders), To ship (pending or processing, and paid or not paid by bank transfer) and Unpaid transfers (bank transfers still waiting for the money, not cancelled). A pill opens `admin/orders?quick=<name>`; the filter form keeps it in a hidden field, so it combines with search, the status selects and paging. Each definition lives once in `OrderModel` (`quickFilter()`, `toShip()`, `unpaidTransfers()`, names in `OrderModel::QUICK_FILTERS`), and each pill shows how many orders it matches (`OrderModel::quickFilterCounts()`). The dashboard counts its unpaid and to-ship cards with the same definitions and links them to these filters, so a card's number is the length of the list it opens. Which payment methods are bank transfers is `SalesStats::$bankTransferMethods`.
- **Bulk actions:** check orders and a bar appears (`orderBulk` in `public/assets/js/order-list.js`, the same pattern as the product list):
  - **Change status** posts the checked ids to `admin/orders/bulk-status`. Each order goes through `OrderStatus::changeMany()`, which uses the normal `change()`: only transitions `Status::next()` allows, with history, events and stock return on cancel. Orders that may not change are skipped; the toast says how many were changed and skipped, and the table is refreshed in place.
  - **Mark as paid** posts the checked ids to `admin/orders/bulk-payment`. Each order goes through `OrderStatus::markPaidMany()`, which uses `markPaid()`: only orders whose payment status may go to paid (pending or failed) change, with history and events; the others are skipped and counted in the toast.
  - **Packing slips** and **pick list** open a print page in a new tab.
  - The server takes at most `Orders::$bulkLimit` orders (default 100) per action and ignores anything that is not a positive id (`OrderSelection`).

## Order detail

- **Actions** (`OrderActions`, `_actions.php`): one button per status and payment status the order may change to now (`Status::next()`, `OrderStatus::nextPaymentStatuses()`), e.g. "Process", "Ship", "Mark as paid". The next fulfilment step is the primary button; "Mark as paid" is primary only when no step is left. "Ship" has a folded note and tracking number/link. Cancelling is a separate danger button with a confirm dialog, since it returns the goods to stock. The buttons post with htmx to `admin/orders/{id}/status` or `/payment`; the answer is the refreshed card plus a toast and, after a change, `HX-Trigger: order-changed`, on which the page reloads the rest of the detail in place (`hx-select="#order-detail"`). Without JavaScript the forms post and redirect back. On small screens the side column (customer's note, then actions) comes first.
- **Timeline** (`OrderTimeline`, `_timeline.php`): status and payment history, online payments and refunds, the shipment (created, last carrier status), internal notes and contact edits, newest first, each with its author (or "Shop" for the system) and time. It replaces the old history table.
- **Internal notes** (`order_notes`, `OrderNotes`): staff add a note from the timeline with htmx; the answer is the refreshed timeline plus a toast. Staff may delete only their own notes (confirm dialog). Notes are never shown on the customer's order page or in e-mails. Both actions are written to the audit log (`order.note`, `order.noteDeleted`, with the note id but not its text) and fire `order.noteAdded` / `order.noteDeleted` (Order, OrderNote). Longest note: `Orders::$noteMaxLength` (2000).
- **Contact and addresses** (`OrderContact`, `OrderContactForm`): while the order is pending or processing (`Order::contactIsEditable()`), the customer card has a folded form for the e-mail, phone, billing address with company ids, and shipping address. The rules are the checkout's, with the Customers rule set (`valid_zip`, `valid_country_code`, `valid_company_id`, …). A change writes a `contact` row to `order_notes` listing the changed parts (shown in the timeline), an audit entry `order.contact` with the changed fields but not their values, and fires `order.contactUpdated` (Order, list of parts). The customer is not notified.
- **Editing items** (lines, quantities, prices) is not possible yet; it needs stock, totals, payments and invoices to follow, and comes later.

## Unpaid orders

Placing an order takes its stock straight away. So that an order nobody pays does not hold the goods for good, the daily `orders:release-unpaid` command (in the platform's schedule) cancels orders that are still **pending** with payment status **pending** or **failed** and were placed more than `Orders::$unpaidOrderLifetime` days ago (default 14; `.env`: `orders.unpaidOrderLifetime`, null or 0 turns it off). Only orders whose payment method's driver `requiresPrepayment()` (bank transfer, online gateways) are cancelled; cash on delivery and any method paid later, or one whose driver no longer exists, are left alone. Paid orders and orders already being processed are never touched.

Staff with `orders.manage` and `admin.settings` change the lifetime under **Orders › Settings** (`admin/orders/settings`, `OrderSettings`), stored with codeigniter4/settings; an empty field or 0 turns it off. `UnpaidOrders` reads `Orders::current()`, the config with the stored value on top, so a change applies at the next run without a deploy; the config and `.env` stay the default.

Each order is cancelled through `OrderStatus::cancelUnpaid()`, which re-checks the status and payment status under the row lock, puts the stock back like a manual cancellation, writes a history row without a user ("Shop" in the timeline) with a note, and fires `order.statusChanged`, so the customer gets the usual cancellation e-mail.

## Order links

Guests reach their order only through signed links: the order page in the e-mails and after checkout, and from there the invoice downloads, the "Pay" button and the withdrawal and complaint forms (`OrderLinks::sign()`). Every such link expires `Orders::$linkLifetimeDays` days after it was made (default 90; `.env`: `orders.linkLifetimeDays`), read when the link is signed, so an e-mail's link counts from when the mail was sent. Null or 0 means links never expire. Staff with `orders.manage` and `admin.settings` change it under **Orders › Settings**, next to the unpaid order lifetime. Signed-in customers open their own orders without a signature, so the lifetime does not affect them.

A link signed without an expiry (made before links expired, or while the lifetime was off) only works while the lifetime is off; otherwise it is treated as expired.

A genuine link past its expiry opens the expired-link page (`ExpiredLinkPage`, status 410) instead of the order. It shows nothing about the order; it offers a sign-in button when the order belongs to an account, and a form "send me a new link" asking for the order's e-mail address, posting to `orders/{public id}/link`. When the address matches the order's (case-insensitive), `OrderLinkRequests` queues the `link` e-mail with a fresh link, always to the order's own address. The answer is the same whether the order exists and the address matched or not. Limits: `Orders::$linkResendsPerHour` requests per client an hour (default 10, IPv6 counted by /64, see `ClientAddress`), and per order one mail every `Orders::$linkResendCooldown` seconds (300) and at most `Orders::$linkResendDailyLimit` a day (5). A tampered or foreign link is still a plain 404.

## Order e-mails

Two optional details, both off so the e-mails stay as they were (`Config\Orders`, `.env`: `orders.<property>`):

- `mailItemImages` puts a small picture (`mailItemImageWidth` pixels, an absolute URL of a JPEG rendition) in each item row of the confirmation: the variant's own first image, else the product's first general one, never another variant's. An item without such a picture has none; a variant that was deleted since still gets its picture.
- `mailProgress` shows four steps above the content of the confirmation, processing, shipped and invoice e-mails: received, paid, being prepared, shipped. The latest reached step is highlighted, the others are done or still to come (an order can be shipped before it is paid, cash on delivery). A cancelled order shows none. The labels are language keys, `Orders.mail.progress.*`. The order page shows the same steps always, regardless of `mailProgress`, which only concerns e-mails, and reuses the `Orders.mail.progress.*` labels.

The order page also shows a small picture in each item row, chosen the same way as for the e-mails, whatever `mailItemImages` says. A signed-in owner sees the page in the account layout (`config('Layouts')->account`, navigation key `orders`, cards like the account pages); a guest with a signed link sees it on the shop layout. Orders gets the layout name from Core's config, so it does not depend on Account.

An add-on adds a line to an item row of the order confirmation e-mail (only that one, not the seller's new-order e-mail) through the `orders.mail.item` [slot](slots.md) (`order`, `item`), for example a delivery estimate for that item: the cell returns inline-styled HTML, or `''`. The platform already prints the item's `variant_label` next to its name and the personalisation (`order_items.personalization`, the text a customer asked to print) under it; the personalisation also appears in the seller's new-order e-mail. A cell cannot hide or restyle those built-in lines, so it should not repeat them: it is for anything else the add-on knows about the item.

The customer gets an e-mail when the order moves to a status in `Orders::$statusMails` that has a template: `shipped` and `cancelled` by default, and `processing`, which is off. A made-to-order shop turns it on by listing it in its `app/Config/Orders.php` (`public array $statusMails = ['processing', 'shipped', 'cancelled'];`) or by appending it from a Registrar (`return ['statusMails' => ['processing']];`; a list is appended to). `.env` cannot add entries to a list. This tells the customer that work has started. The texts are language keys, `Orders.mail.processing.*`; `timing` is empty by default and a shop fills it in its own `app/Language/<locale>/Orders.php` to say when the parcel should leave ("We usually send it within 5 working days."), which then shows as a second paragraph.

A status mail is dropped when it is sent if the order has moved on by then: the processing mail never goes out for an order that has already shipped or been cancelled (the queue ran late, or a carrier sync stepped the order from pending through processing to shipped at once), and the customer gets only the mails of the later statuses that are switched on. A status listed in `statusMails` that has no template is logged and skipped.

## Print pages

`admin/orders/print/packing-slips?order_ids[]=…` and `admin/orders/print/pick-list?order_ids[]=…` (`PrintController`) render without the admin layout (`Views/Admin/print/layout.php`), with `public/assets/css/print.css` (A4, one order per page on paper) and a print button (`public/assets/js/print-page.js`).

- **Packing slip:** seller from the Seller settings, where the parcel goes (pickup point or shipping address), shipping and payment method, the lines with SKU, variant and quantity (no prices) and the customer's note.
- **Pick list:** the lines of the selected orders added up by SKU (`PickList`), with the orders each line belongs to.

Links to them carry `hx-boost="false"` and `target="_blank"`, so they always load as a full page in a new tab.
