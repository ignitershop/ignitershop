# Wishlist

The `Wishlist` domain lets visitors save products they like ("Obľúbené"), shows the shop which products people save, and turns that into a discount offer e-mailed to the customers who saved a product and agreed to marketing e-mails.

## On the storefront

- **The heart.** Product cards and the product page show a heart (`Cells\WishlistButton::render`). It is a plain POST form to `wishlist/toggle` (CSRF, works without JavaScript and redirects back); htmx swaps in the new button, refreshes the page's CSRF fields out of band and triggers `wishlist-updated`. The button has `aria-pressed` and a label with the product name. On the product page the variant chosen at the time is saved with the product.
- **The list.** `wishlist` lists the saved products that are still visible, with a "Remove" button per product. It is `noindex`. A signed-in customer is sent on to `account/wishlist`, the same list inside the account (`Views\Shop\account`, on the layout named in `Config\Layouts::$account`); guests stay on `wishlist`. The cards link to the product page and have no "Add to cart" button.
- **The header** shows a heart with the count (`Cells\WishlistButton::header`), reloaded from `wishlist/count` on `wishlist-updated`.
- **The account navigation** gets a "Wishlist" entry (`account-wishlist`) through `IgniterShop\Account\Config\Account::$navigation`, which any domain can extend from its Registrar.
- The Shop and Catalog domains render the cells only when `class_exists()` finds them, so neither depends on this domain.

Changes are rate limited per IP address and per session (`changes` per `changeSeconds`, 30 per minute); above that the toggle answers 429 with the message (`X-Swap-Error` lets htmx show it).

## Guests and accounts

- A signed-in customer's list belongs to the account (`wishlists.user_id`, one per account) and is deleted with it.
- A guest's list is created on the first save and found through the `wishlist` cookie (only the list's ULID, httponly, SameSite=Lax, secure in production, `lifetimeDays`). A list of an account is never shown through the cookie.
- On login (`login` event) the guest list is merged into the account's list (products not on it yet, up to `maxItems`, keeping the date they were saved) and the cookie is deleted. Without an account list the guest list simply becomes the account's.
- With guests switched off the heart is a sign-in link and the list page asks to sign in.
- `wishlist:prune` (daily, `app/Config/Tasks.php`) deletes guest lists untouched for `lifetimeDays`.

## Insights and offers

Marketing › Wishlists (`admin/wishlist`, permission `wishlist.manage`, granted to admins and superadmins) ranks products by the number of lists that hold them, for the last 30, 90 or 365 days or all time (`periods`), with:

- lists of accounts and of guests,
- **reachable** customers: accounts whose customer record has marketing consent (`customers.marketing_consent_at`) and is not erased. Guests are counted but never reachable.

The product edit page shows "On N wishlists" under the product name (`Cells\ProductWishlists`).

**Offer a discount** (also needs `discounts.manage`, because it creates a coupon; without it the button is hidden) opens a form under the row (htmx; its own page without JavaScript): percentage or fixed amount, an optional code (else `couponPrefix` + 8 random characters), validity, total uses and uses per customer, signed-in customers only, and whether to e-mail it. `Services\WishlistOffers` creates the coupon through the Discounts domain (`DiscountAdmin::create`, product scope, audited, visible in Marketing › Discounts) and records it in `wishlist_offers`.

When e-mailing is ticked, `Libraries\WishlistOfferMailer` queues one `wishlist-offer` job per reachable customer on `mailQueue` and records it in `wishlist_offer_recipients` (unique per offer and customer, so nobody gets the same offer twice). Before sending it checks again that the customer still has consent, is not erased, still has the product on the list and that the coupon is still usable. The e-mail uses the shared frame (IgniterShop\Mail) with the code, the validity, a button to the product, the seller in the footer and a signed link that withdraws marketing consent (`wishlist/unsubscribe/{customer id}`), also sent as `List-Unsubscribe` with `List-Unsubscribe-Post` (one-click; that POST has a CSRF exception in the app Registrar and checks the signature instead).

## Settings and configuration

Marketing › Wishlists › Settings (`admin/wishlist/settings`, superadmins: `admin.settings`) stores `guestsEnabled` and `maxItems` with codeigniter4/settings; `Config\Wishlist::current()` puts them over the defaults. Changes go to the audit log (`settings.saved`).

`IgniterShop\Wishlist\Config\Wishlist`, overridable in `.env` with the prefix `wishlist.`:

| Key | Default | Meaning |
|---|---|---|
| `guestsEnabled` | `true` | guests keep a list in a cookie (admin setting) |
| `maxItems` | 100 | products per list (admin setting) |
| `cookieName` | `wishlist` | the guest cookie |
| `lifetimeDays` | 180 | cookie lifetime and age of guest lists `wishlist:prune` deletes |
| `changes`, `changeSeconds` | 30, 60 | rate limit of the heart per IP and per session |
| `adminPerPage` | 25 | products per page of the ranking |
| `periods` | `[30, 90, 365, 0]` | periods of the ranking in days, 0 = all time |
| `couponPrefix` | `FAV` | prefix of generated coupon codes |
| `mailQueue` | `emails` | queue of the offer e-mails |
| `productSummaryProvider` | set by Shop | where the list page reads its products (see below) |

## Extension points

- Events: `wishlist.changed` (product id, saved: bool, user id or null) after every save or removal; `wishlist.offerCreated` (offer id, product id, discount id, e-mails queued).
- `Cells\WishlistButton` and `Cells\ProductWishlists` for other storefront or admin views.
- `Services\WishlistInsights` (ranking, reachable customers, recipients) for reports or other campaigns.
- The list page reads name, link, photo and price of the saved products through `IgniterShop\Shop\Contracts\ProductSummaryProviderInterface`, set in `productSummaryProvider`. The Shop domain registers its storefront catalogue there (`StorefrontProductSummaries`), so Wishlist does not depend on Shop. The cart reads its line photos and links the same way (`Cart::$productSummaryProvider`).

## Privacy

The guest cookie holds only a random id and serves the feature the visitor asked for. Offer e-mails go only to customers with marketing consent and each one can withdraw it with one click. The lists are not in the customer's GDPR data export yet.
