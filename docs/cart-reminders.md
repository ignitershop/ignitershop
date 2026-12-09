# Cart reminders

The Cart domain can send one reminder e-mail about a cart that was left without an order: the items with their pictures and prices, a "Dokončiť objednávku" (complete your order) button that brings the cart back in the visitor's browser, and a one-click unsubscribe. It is **off by default**; nothing is stored for it or sent until the owner turns it on in **Marketing › Cart reminders** (`admin/cart-reminders`, `admin.settings`).

## Who gets a reminder

`IgniterShop\Cart\Services\CartReminderService` picks a cart when all of these hold:

- it has no order, and at least one line that can still be bought (CartCalculator, in the cart's language);
- it has an address: the e-mail typed at checkout, or the e-mail of the account the cart belongs to;
- its last change (`carts.updated_at`) is older than `delayHours` (3) and newer than `maxAgeHours` (72);
- it had no reminder yet; or, when `secondReminderAfterHours` is above 0, exactly one, sent at least that many hours ago;
- the address is not in `cart_reminder_optouts` (unsubscribed);
- no order was placed with the address since the cart was created (bought on another device, for example);
- with `requireMarketingConsent` (the default): the cart has marketing consent (`carts.marketing_consent_at`, the box ticked at checkout) and its customer (`carts.customer_id`), if any, was not anonymised, or its customer has consent (`customers.marketing_consent_at`, not anonymised).

Erasing a customer (`CustomerService::anonymise()`, event `customer.erased`) clears the e-mail, the marketing consent and the addresses on their carts, found by the customer id or the e-mail typed at checkout (`CartService::forgetCustomer()`), so no reminder goes out and nothing personal waits for `cart:prune`.

Sending marks the cart (`reminder_sent_at`, `reminder_count`) without touching `updated_at`, so a reminder never counts as cart activity. A cart is claimed with a conditional update, so two overlapping runs never send twice. The queue worker checks every rule once more right before sending, so a cart ordered or an address unsubscribed in the meantime gets nothing.

## Where the address and consent come from

The checkout already had an unticked marketing consent box (recorded on the customer when an order is placed). While reminders are on, the checkout also posts the e-mail field and that box to `checkout/contact` (htmx, on change) and keeps them on the visitor's own cart with the language (`carts.email`, `carts.marketing_consent_at`, `carts.locale`). With `requireMarketingConsent` the address is only kept while the box is ticked, and unticking it clears both. The consent text in Checkout and Account mentions the reminder of an unfinished purchase.

## Legal note

Marketing e-mails need prior consent (ePrivacy Directive 2002/58/EC, art. 13(1)); art. 13(2) exempts e-mail to existing customers whose address the seller got in the context of a sale, about its own similar products and with an easy opt-out in every message, but a visitor who left a cart has not bought yet. Each EU country transposes these rules in its own act, so the national details come from a [country pack](country-packs.md) or the shop's lawyer. A single service reminder about one's own unfinished order is often sent on legitimate interest (GDPR art. 6(1)(f)) instead, but that reading is not settled and regulators differ. The shop therefore defaults to the conservative option, consent only (`requireMarketingConsent = true`). Turning it off sends on legitimate interest: do that only after the privacy policy describes the reminder (what, when, how to object) and a lawyer has confirmed it. Either way:

- every reminder has a one-click unsubscribe link and `List-Unsubscribe` / `List-Unsubscribe-Post` headers (RFC 8058);
- the opt-out list stores only the SHA-256 of the lowercased, trimmed address;
- the e-mail names the seller (Seller settings) in the footer, and Reply-To is `Seller.email` when set;
- unsubscribing stops cart reminders only; marketing consent on the customer record is managed in the account profile.

## Links

Both links are signed (michalsn/codeigniter-signed-url); the cart's ULID or the address hash alone open nothing, and a tampered link is a 404.

- `cart/restore/{public id}` expires after `linkLifetimeHours` (168). It points the cart cookie at the cart and opens the cart page. A cart with an order or an expired link is refused with a message on the cart page. A cart that belongs to an account sends the visitor to sign in; the login then picks the cart up from the cookie. If the visitor had another cart in this browser, the cookie now points at the reminded one.
- `cart/unsubscribe/{sha-256}` never expires. GET shows a confirmation button; POST records the opt-out. Mail clients POST to it directly (one-click), so the route is in the CSRF `except` list of the app Registrar.

## Config

`IgniterShop\Cart\Config\CartReminders` holds the defaults (overridable in `.env` with the `cartreminders.` prefix). The admin page stores `enabled`, `requireMarketingConsent`, `delayHours`, `secondReminderAfterHours` and `maxAgeHours` with codeigniter4/settings, and `CartReminders::current()` puts them on top of the defaults; everything that sends or offers reminders reads that.

| Key | Default | Meaning |
|---|---|---|
| `enabled` | `false` | Feature flag: store contact data at checkout and send reminders |
| `requireMarketingConsent` | `true` | Only carts or customers with marketing consent |
| `delayHours` | `3` | Hours since the cart's last change before a reminder |
| `maxAgeHours` | `72` | Carts untouched for longer are left alone |
| `secondReminderAfterHours` | `0` | Hours after the first reminder for a second one; 0 = only one |
| `linkLifetimeHours` | `168` | Validity of the restore link |
| `batchSize` | `200` | Carts per run |
| `statsDays` | `30` | Period of the dashboard figures |
| `mailQueue` | `emails` | Queue of the e-mails |
| `imageWidth` | `80` | Width of the product images in the e-mail, px |


## How to turn it on

1. Make sure the e-mail queue worker runs (`php spark queue:work emails`) and the scheduler is enabled (`php spark tasks:enable`, cron `* * * * * php spark tasks:run`).
2. Check the privacy policy mentions the reminder.
3. Preview what would be sent: `php spark cart:remind --dry-run` (works while disabled; prints the cart id, a masked address, the reminder number and the number of lines).
4. Turn on **Send reminders** in Marketing › Cart reminders, and set the timing there. Changes are recorded in the audit log.

`app/Config/Tasks.php` runs `cart:remind` every 15 minutes; while disabled it does nothing.

## Admin

The dashboard shows a card to staff with `orders.manage` (a `DashboardNoticeProviderInterface`, `CartReminderNotice`): carts reminded in the last `statsDays` days and how many of them became orders. It appears while reminders are on or while there is something to report.

## Extension points

- The e-mail is the view `IgniterShop\Cart\Views\Email\reminder`; an installation can override it like any view.
- The job is `cart-reminder` (`CartReminderJob`), registered from the Cart Registrar.
