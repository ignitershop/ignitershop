# Page slots

A page slot is a named place in a domain's view where other domains render their own cards, buttons or lines. The page that owns the slot never names those domains, so the dependency points the right way: Invoices adds its documents to the order detail, the order detail knows nothing about invoices.

## How it works

The host view calls the `slot()` helper with the slot name and the parameters its cells receive:

```php
<?= slot('orders.admin.show', ['order' => $order]); ?>
```

A domain registers its cells in `IgniterShop\Core\Config\Slots` from its `Config/Registrar.php`. `cells` is a list, so the entries of every domain are appended:

```php
public static function Slots(): array
{
    return ['cells' => [
        ['slot' => 'orders.admin.show', 'cell' => OrderInvoices::class . '::admin', 'order' => 10],
    ]];
}
```

`slot()` renders every cell of the slot with `view_cell()`, lowest `order` first; an entry without `order` counts as 100, and equal orders are sorted by the cell name, so the result does not depend on the order the domains are discovered in. A cell registered twice renders once. A slot without cells renders nothing.

The cell is a plain class with a public method. `view_cell()` passes the slot's parameters to it by name, so the method takes exactly those parameters (`admin(Order $order)`), or one array. A cell returns `''` when it has nothing to show, and checks permissions itself where the host page does not already guard them.

An installation or another package adds its own cells the same way, from its own Registrar.

### Switching a cell off

The registered lists are appended, so a cell cannot be removed by overriding `cells`. List it in `Slots::$disabled` instead, as `Class::method` as it is registered (the class name is matched without regard to case or a leading backslash). The installation's `app/Config/Registrar.php` returns the list, which is appended to the others:

```php
public static function Slots(): array
{
    return ['disabled' => [
        \IgniterShop\Wishlist\Cells\AccountWishlist::class . '::dashboard',
        \IgniterShop\Mail\Cells\AccountHelpLine::class . '::dashboard',
    ]];
}
```

`.env` cannot add list entries, so it does not work for this. A disabled cell is neither rendered nor looked up.

## Slots of the platform

| Slot | Page | Parameters | Cells |
|---|---|---|---|
| `orders.admin.show` | admin order detail, side column | `order` (`Order`) | Invoices: documents and "issue now" (10); Returns: withdrawal and complaints (20) |
| `orders.shop.show` | the customer's order page, after the order | `order` (`Order`) | Invoices: download links (10); Returns: withdrawal button and complaints (20); Account: "Create an account" for a guest (30) |
| `orders.mail.item` | the item rows of the order confirmation e-mail, under the item's name, its variant label and the platform's own personalisation line | `order` (`Order`), `item` (`OrderItem`) | none (an add-on's line for the item, e.g. a delivery estimate; it cannot hide or restyle the built-in variant label and personalisation lines, so it should not repeat them; inline styles only, `''` for an item it has nothing for) |
| `catalog.admin.product` | admin product edit, under the name | `productId` (`int`) | Wishlist: "on N wishlists" (10) |
| `shop.product.details` | storefront product page, above the buy box (after the short description and the made-to-measure notice) | `product` (`ProductPageContext`) | none (a package's call to action, e.g. a link to its request form) |
| `shop.product.buy` | storefront product page, in the buy box in place of the cart button while a variant that needs personalisation is chosen; rendered only for a product with such a variant | `product` (`ProductPageContext`) | none (an add-on's way to order a personalised variant, e.g. a link to its request form) |
| `shop.product.facts` | storefront product page, under the row of parameters, care and delivery | `product` (`ProductPageContext`) | none |
| `account.dashboard` | the customer account dashboard, in a two-column grid above the recent orders | `customerId` (`int`), `userId` (`int`: the signed-in account) | Orders: latest order with its progress and a "Pay" link (10, full width, `sm:col-span-2`); Account: default shipping and billing address, full width (15); Wishlist: saved products (20); Mail: help line, when `Mail::$emailHelpLine` is on (90) |
| `customers.admin.actions` | admin customer detail, header buttons (not for an anonymised customer) | `customerId` (`int`), `userId` (`int` or null: the linked account) | Account: GDPR export and erasure (10) |
| `customers.admin.consents` | admin customer detail, inside the consents card | `customerId`, `userId` | Orders: terms accepted with each order (10) |
| `customers.admin.show` | admin customer detail, main column after the addresses | `customerId`, `userId` | Orders: orders and revenue (10); Invoices: invoices and credit notes (20); Returns: withdrawals and complaints (30) |

## The product page

The storefront product page passes its cells an `IgniterShop\Shop\Data\ProductPageContext` as `product`: the product id and name, the variant chosen when the page opens, whether it is made to measure, which variants need personalisation (`Availability::Personalized`) and whether all of them do, and the storefront values of the [product extensions](catalog-admin.md#product-extensions) (`$product->value('gift_wrap', 'wrappable')`). A cell returns `''` for a product it has nothing to offer.

A variant that needs personalisation is never put into the cart: while one is chosen, the buy box hides the cart button and shows what the `shop.product.buy` cells render, then a note that such pieces cannot be returned without a reason. When no cell renders anything (no add-on offers a way to order it), the page says, in neutral words, that the variant cannot be added to the cart and the customer should get in touch (`Shop.product.personalizeUnavailable`).

## Related extension points

- Slots are for places inside a domain's page. What every storefront page carries (cells in the `<head>` or at the end of `<body>`, scripts, CSP origins) goes through `ShopLayout` and `ContentSecurity` instead, see [Extending the layouts](layout-extensions.md). Both order their entries the same way (`OrderedList`).
- Lists of columns use a provider rather than a cell per row: the admin customer list takes columns from `Config\Customers::$listColumns` (`CustomerListColumnsInterface`, see [Customers](customers.md)); Orders adds the order count and revenue.
- The admin sidebar, the admin search, dashboard notices and invoice detail cards have their own registries, see [Admin UI](admin-ui.md) and [Invoices](invoices.md).
- The seller form in Settings takes the placeholders of the business ids from `IgniterShop\Settings\Config\SellerForm::$businessIdExamples` (`IgniterShop\Core\Contracts\BusinessIdExamplesInterface`), which Customers fills with its business id formats.
