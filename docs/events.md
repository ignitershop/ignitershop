# Events

The platform fires [CodeIgniter events](https://codeigniter.com/user_guide/extending/events.html) when something happens that another domain, a country pack, an add-on or the installation may want to react to. This page lists every event the platform fires, its arguments and who listens to it inside the platform.

## Listening

Put listeners in a `Config/Events.php` of your namespace (an add-on, a country pack, or the installation's `app/Config/Events.php`). CodeIgniter loads the `Config/Events.php` of every discovered namespace:

```php
use CodeIgniter\Events\Events;
use IgniterShop\Orders\Entities\Order;

Events::on('order.placed', static function (Order $order): void {
    // queue the work; never do slow I/O here
});
```

Rules that hold for every event:

- **Synchronous.** Listeners run inside the request (or the spark command) that fired the event, one after another. An exception in a listener reaches the code that fired it: after `order.placed` the order exists, but the customer would see an error page. Catch what you can and push slow or failing work (e-mails, API calls) to a queue, as the platform does.
- **After the write.** Domain events fire after their change is saved and, where the service uses a transaction, after it is committed. The catalog change signals and `catalog.stockChanged` are the exception: they come from model callbacks and `StockService`, which may run inside a caller's transaction (placing an order, an import). Don't assume the change is committed there; queue a job that reads the database later.
- **Entities are fresh.** Where an entity is passed, it is read again after the change (an order with its new status, a review with its new status).
- **Optional extra arguments.** Give every argument after the first a default in your listener (`?Status $from = null`), as the platform's own listeners do, so a listener keeps working if an argument is added.

## Stability

Until 1.0 no event is frozen. Two groups differ in intent:

- **Extension points**: the domain events below (`order.*`, `invoice.issued`, `inquiry.*`, `withdrawal.*`, `complaint.*`, `review.changed`, `wishlist.*`, `account.deleted`, `customer.erased`, the `catalog.*` signals and `settings.saved`). They describe what happened in the business and are meant for add-ons and installations.
- **Audit signals**: `customer.updated`, `customer.exported`, `customer.anonymised`, `staff.*`, `user.passwordSet` and `user.passwordChanged`. They exist mainly so the Audit domain can log staff actions without depending on the domains that perform them; their payloads are shaped for the log. You may listen to them, but expect them to follow the audit log's needs. Like the domain events they are fired by the services, so your own code calling the same service fires them too.

## Catalog

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `catalog.productChanged` | `int $productId` | A product, one of its variants, translations or images was inserted, updated or deleted through its model; also after products are added to or removed from a category, or their categories are replaced (`ProductService`). | Catalog: reindex the product in search |
| `catalog.categoryChanged` | `int $categoryId` | A category or its translation was written through its model. | Catalog: reindex all products (ignores the id) |
| `catalog.optionChanged` | `int $optionValueId` | An option value or its translation was written through its model. | Catalog: reindex all products (ignores the id) |
| `catalog.stockChanged` | `StockMovement $movement`, `int $productId` | After every stock movement (`StockService::EVENT`): an order, a cancellation, a manual change, an import. | Catalog: reindex the product |

The first three come from `IgniterShop\Catalog\Models\SignalsChanges`, a model trait (`initChangeEvents()`). Like the audit trait it sees only model writes with ids: a bare `where()->update()` or a query builder write fires nothing, so code that writes that way triggers `catalog.productChanged` itself. The nightly `search:reindex --fresh` catches anything missed.

The platform's search listener ignores the id of `catalog.categoryChanged` and `catalog.optionChanged` and queues a full product reindex: a category's name and visibility end up in the documents of its products and of its subcategories' products, and an option value in every variant that uses it, so a targeted reindex would have to resolve the category tree and the variants first. The id is passed for listeners of your own (a cache keyed by category, a feed) and for a smarter reindex later.

## Orders

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `order.placed` | `Order $order` | An order was placed and committed (`OrderPlacementService`). | Orders: queue the confirmation e-mail, the seller's new-order e-mail and the low-stock e-mail; Inquiries: link accepted quotes to the order |
| `order.statusChanged` | `Order $order`, `Status $from`, `Status $to` | The order status changed (staff, a payment, a carrier, the system). | Orders: a manual shipment follows the order, the customer e-mails of `Orders::$statusMails`, audit log; Invoices: issue the invoice when the order ships, for the methods in `Invoices::$issueOnShipment`; Discounts: give discount uses back on `cancelled` (`Discounts::$releaseOnCancel`) |
| `order.paymentStatusChanged` | `Order $order`, `PaymentStatus $from`, `PaymentStatus $to` | The payment status changed (a gateway notification, staff). | Orders: audit log; Invoices: issue the invoice when paid, a credit note when refunded |
| `order.refunded` | `Order $order`, `PaymentTransaction $refund`, `?int $userId` | A refund went through an online gateway. `$userId` is the staff member, null for the system. | Orders: audit log |
| `order.refundResolved` | `Order $order`, `PaymentTransaction $refund`, `?int $userId` | Staff settled a refund the gateway did not report on (refunded or failed, see `$refund->status`). A refunded one also fires `order.refunded`. | Orders: audit log |
| `order.contactUpdated` | `Order $order`, `list<string> $changed` | Staff changed the order's contact details; `$changed` holds the changed parts (`email`, `phone`, `billing_address`, `shipping_address`). | none |
| `order.noteAdded` | `Order $order`, `OrderNote $note` | Staff added an internal note. | none (the audit entry is written directly) |
| `order.noteDeleted` | `Order $order`, `OrderNote $note` | Staff deleted their note. | none (the audit entry is written directly) |

`Status` and `PaymentStatus` are the enums in `IgniterShop\Orders\Enums`; the entities are in `IgniterShop\Orders\Entities`.

## Invoices

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `invoice.issued` | `Invoice $invoice` | An invoice or a credit note was issued: numbered, its PDF (and e-invoice XML) stored and the customer e-mail queued when `Invoices::$customerMail` is on. `Invoice::isCreditNote()` tells the two apart. | Slovak pack: queue the document (and, optionally, the gateway payment) for KROS |

## Inquiries

Requests of every type a package registers (`IgniterShop\Inquiries\Entities\Inquiry`; `Inquiry::type()->key()` tells them apart, see [Inquiries and quotes](inquiries.md)).

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `inquiry.submitted` | `Inquiry $inquiry` | A customer sent a request (after the confirmation e-mails are queued). | none |
| `inquiry.quoted` | `Inquiry $inquiry`, `array $before` | Staff sent or revised a quote. `$before` holds the previous `price_gross`, `tax_class_id`, `production_days` and `valid_until`. | Audit: log the change |
| `inquiry.statusChanged` | `Inquiry $inquiry`, `InquiryStatus $from`, `InquiryStatus $to` | The status moved: quoted, declined, accepted by the customer, or expired (`inquiries:expire`). | Audit: log the change |

## Returns

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `withdrawal.submitted` | `Withdrawal $withdrawal` | A customer withdrew from the contract online. | none |
| `withdrawal.statusChanged` | `Withdrawal $withdrawal`, `WithdrawalStatus $from`, `WithdrawalStatus $to` | Staff moved a withdrawal on. | Audit: log the change |
| `complaint.submitted` | `Complaint $complaint` | A customer filed a complaint. | none |
| `complaint.statusChanged` | `Complaint $complaint`, `ComplaintStatus $from`, `ComplaintStatus $to` | Staff moved a complaint on. | Audit: log the change |

Entities are in `IgniterShop\Returns\Entities`, the status enums in `IgniterShop\Returns\Enums`.

## Reviews

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `review.changed` | `Review $review`, `string $action` | After every change (`ReviewService::EVENT`); `$action` is `submitted`, `approved`, `rejected`, `replied` or `deleted`. The product's star counts are already updated. | none |

## Wishlist

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `wishlist.changed` | `int $productId`, `bool $saved`, `?int $userId` | A product was saved to or removed from a list; `$userId` is null for a guest list. | none |
| `wishlist.offerCreated` | `int $offerId`, `int $productId`, `int $discountId`, `int $queued` | Staff created an offer for a product's fans; `$queued` is the number of e-mails queued. | none |

## Customers and accounts

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `account.deleted` | `int $userId` | A user account was deleted and its customer records anonymised, by the customer or by staff (GDPR erasure; `AccountDeletion::delete()`). | Audit: `user.deleted`, without a user when customers delete their own account |
| `user.pruned` | `int $userId` | An account that was never activated was deleted by `users:prune-inactive`. | Audit: `user.pruned`, without a user |
| `customer.updated` | `int $customerId`, `array $before`, `array $after` | A customer's details were saved (`CustomerService::updateDetails()`, the admin edit); `$before` and `$after` hold `CustomerService::EDITABLE_FIELDS`. | Audit: which fields changed, never their values |
| `customer.exported` | `int $customerId` | Staff downloaded a customer's personal data export (`PersonalDataExport::buildForStaff()`; the customer's own download fires nothing). | Audit |
| `customer.erased` | `int $customerId`, `string $email` | A customer record was anonymised (`CustomerService::anonymise()`, by any path), inside its transaction; `$email` is the former address, lower-cased. Listeners erase what their domain keeps about the person. | Cart: clears e-mail, consent and addresses on the carts; Reviews: anonymises the author, drops the IP and photos |
| `customer.anonymised` | `int $customerId`, `string $reason`, `bool $accountDeleted` | Staff anonymised a customer (GDPR erasure; `AccountDeletion::eraseCustomer()`). A deleted account fires `account.deleted` first. | Audit |

## Staff

Fired by `IgniterShop\Users\Services\StaffService` (`staff.twoFactorLocked` by `IgniterShop\Users\Authentication\StaffEmail2FA`) and, for `user.passwordSet` and `user.passwordChanged`, by `IgniterShop\Users\Services\PasswordService`.

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `staff.invited` | `User $user`, `string $group` | A staff member was invited. | Audit |
| `staff.created` | `User $user`, `string $group` | A staff account was created with a one-time password (`php spark staff:create`). | Audit |
| `staff.groupChanged` | `User $user`, `string $from`, `string $to` | A staff member's group changed. | Audit |
| `staff.deactivated` | `User $user` | A staff account was deactivated (banned). | Audit |
| `staff.activated` | `User $user` | A deactivated staff account was activated again. | Audit |
| `staff.passwordResetForced` | `User $user` | A superadmin forced a password reset. | Audit |
| `staff.twoFactorLocked` | `User $user`, `string $ip` | A staff member's pending login ended after too many wrong e-mailed codes (`StaffEmail2FA`). | Audit |
| `user.passwordSet` | `User $user` | A user set a new password after a forced reset or an invite. | Audit (staff only) |
| `user.passwordChanged` | `User $user` | A user changed their own password, with the current one (`PasswordService::change()`, `admin/profile`). | Audit (staff only) |

`User` is `CodeIgniter\Shield\Entities\User`.

## Settings

| Event | Arguments | When | Listeners in the platform |
|---|---|---|---|
| `settings.saved` | `string $group`, `array $before`, `array $after` | A group of admin settings was saved, or imported by `catalog:import`. `$group` is the settings class (`Shop`, `Admin`, `Seller`, `Mail`, `Menu`, `Consent`, `CartReminders`, `Reviews`, `Wishlist`, `Home`, `About`, `Languages` (key `enabled`: the switched-on locales besides the default, comma-separated), or any group the catalog import's settings section writes); `$before` and `$after` map the changed keys to their values, with secrets masked. | Audit: one entry with the changed keys; Shop: refresh the cached shop name when `Shop` changed |

## Framework events the platform listens to

These come from CodeIgniter Shield, not from the platform; they are listed so you know what already happens on them.

| Event | Listeners in the platform |
|---|---|
| `login` | Cart: merge the guest cart into the user's; Wishlist: merge the guest list; Customers: link a guest customer record with the same verified e-mail; Audit: staff logins |
| `logout` | Audit: staff logouts |
| `failedLogin` | Audit: failed logins to staff accounts |
