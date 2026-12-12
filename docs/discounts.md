# Discounts

Domain `Discounts`: automatic discounts and coupon codes. It plugs into the discount step of `CartCalculator` through `DiscountProviderInterface` (selected in the `Cart` config by the domain's Registrar). Without the domain the cart uses `NoDiscount`: nothing is discounted and every code is refused.

## What a discount is

| Field | Meaning |
|---|---|
| type | `percentage` (value in basis points, 1000 = 10 %), `fixed_amount` (gross cents) or `free_shipping` |
| scope | `order` (every line), `categories` (lines of products in the categories or any category below them) or `products` |
| code | optional coupon code, stored upper case, unique, compared case-insensitively; no code = automatic discount |
| min_goods_gross | the cart's goods subtotal (all lines, before discounts, VAT included) must reach it |
| starts_at / ends_at | validity window |
| usage_limit | orders that may use it in total |
| usage_limit_per_customer | uses per customer; a customer is the order e-mail (case-insensitive) or the signed-in user |
| first_order_only | only for a customer without an earlier order that was not cancelled |
| logged_in_only | only for signed-in customers |
| is_active | switched off instead of deleted (orders keep a snapshot, usage rows refer to the rule) |

Names are per locale (`discount_translations`) and are what customers see in the cart, at checkout, on the order and on the invoice.

## Money

All in integer gross cents.

- **Percentage:** rounded half up once, on the total of the eligible lines.
- **Fixed amount:** at most what the eligible lines cost.
- The goods amount is spread over the eligible lines in proportion to their value with the largest-remainder method (`CartCalculator::allocate`), so the parts add up exactly and no line goes below zero. `CartCalculator` caps every line again, whatever a provider returns.
- **VAT:** a discount counts at the rates of the lines it was taken off. Per discount and rate, its VAT is `round(gross × rate / (100 + rate))`, and it is subtracted from the breakdown. Shipping and the payment fee are still split over all goods in proportion (domain model).
- **Free shipping** sets the shipping price to 0 (`CartTotals::$shippingDiscountGross` keeps the waived price). It is not a negative line, so `discount_gross` covers goods only.
- **Made-to-measure quote lines** (`cart_items.inquiry_id`) are not discounted unless `Discounts::$discountMadeToMeasure` is on.

## Which discounts apply

The provider checks the cart's coupon and every automatic discount in force, computes each candidate alone on the whole cart, then asks the stacking policy which ones apply. The chosen ones are applied in order, each on what the previous ones left.

The default policy `BestSingleDiscount`: a valid coupon replaces every automatic discount; otherwise the automatic discount worth the most (goods + shipping) applies. Discounts never stack.

## Coupon codes in the storefront

- Cart: `POST cart/coupon` (`coupon_code`) and `POST cart/coupon/remove`; htmx swaps the cart partial with its totals.
- Checkout: `POST checkout/coupon` and `POST checkout/coupon/remove`; htmx swaps the coupon block and the totals out of band (the totals of the order bar at the top of the page too). The code field is behind a "Have a coupon code?" link and is open only after a failed attempt; an applied code is always shown. The fields sit in the order summary but belong to two small forms outside the checkout form (`form="…"`).
- `CartService::applyCoupon()` stores a code only when it applies; otherwise the cart keeps its previous code and the reason is shown (unknown, expired, used up, minimum, sign-in needed, not for these items, already used, first order only).
- Brute force: `CouponThrottle` allows `Cart::$couponAttempts` (10) attempts per `Cart::$couponAttemptSeconds` (600), counted separately per IP address and per session.

## Orders

- Placement recomputes the totals with the checkout e-mail and user, so per-customer and first-order conditions are checked at the latest there. A coupon on the cart that no longer applies fails the placement with its reason; the order is never placed silently without the discount the customer saw.
- In the placement transaction `redeem()` locks the discount rows (`SELECT … FOR UPDATE`), checks the limits again, writes `discount_usages` (order, amounts) and increments `used_count`. Two orders can never take the last use.
- `orders.discounts` is the snapshot: per discount its id, name, code, type, goods gross, waived shipping and the goods part per VAT rate (gross, VAT). `orders.discount_gross` is the goods total and `orders.coupon_code` the applied code. `order_items.discount_gross` is what was taken off each line.
- Cancelling an order gives its uses back (`released_at`, `used_count − 1`), unless `Discounts::$releaseOnCancel` is off.
- Online payments charge `total_gross`, which is after discounts.

## Invoices, KROS and refunds

- Each discount is a negative invoice line per VAT rate with exactly the amounts of `orders.discounts`, named by the discount (and its code). So the invoice breakdown equals the order's. KROS items are built from the invoice lines, and credit notes negate them.
- Orders from before the snapshot existed fall back to splitting `discount_gross` over all goods.
- Withdrawals keep each returned piece's share of its line's discount (`items[].discount_gross`), so the refund suggestion is what the customer paid for those pieces.

## Admin

`admin/discounts` (permission `discounts.manage`, granted to `superadmin` and `admin`): a list with htmx search (name, code) and filters (status, type), create and edit, usage statistics (orders, discount on goods, shipping waived, the latest orders). Changes of the rule and its names are audited through the models; target changes are logged as `discount.targets`.

## Config (`IgniterShop\Discounts\Config\Discounts`)

| Property | Default | |
|---|---|---|
| `stackingPolicy` | `BestSingleDiscount::class` | class implementing `StackingPolicyInterface` |
| `discountMadeToMeasure` | `false` | discount made-to-measure quote lines |
| `releaseOnCancel` | `true` | a cancelled order gives its uses back |
| `perPage` | `25` | admin list |

The coupon throttle lives in `IgniterShop\Cart\Config\Cart` (`couponAttempts`, `couponAttemptSeconds`).

## Extension points

- **`IgniterShop\Cart\Contracts\DiscountProviderInterface`**: replace the whole discount engine (`Cart::$discountProvider`). `apply(DiscountContext): DiscountResult` returns the applied discounts as per-line amounts plus waived shipping, and a coupon error; `redeem()` records usage inside the placement transaction and throws `DiscountUnavailableException` to fail it.
- **`IgniterShop\Discounts\Contracts\StackingPolicyInterface`**: decide which discounts combine and in which order (`Discounts::$stackingPolicy`), e.g. "automatic + coupon" or "everything, best first".
