# Inquiries and quotes

A customer asks for something the shop does not sell off the shelf: a product in their own dimensions, a gift wrap, a printed text, whatever a request type describes. The seller answers with a quote (price per piece including VAT, production time, validity, a message) or declines with a reason. Accepting the quote through the signed link from the e-mail puts it into the cart at the quoted price; the order line cannot be withdrawn from (`order_items.is_made_to_measure`).

Every request has a **type**. The life of a request is the same for all of them and belongs to the Inquiries domain (`IgniterShop\Inquiries`): numbering (`Inquiries::$numberPrefix`), photos, the admin list and detail (`admin/inquiries`, `orders.manage`), quotes and their revisions, the signed quote page, accepting into the cart, expiry (`inquiries:expire`), the e-mails and the audit log. A type only decides what the customer fills in, what is stored and how it is shown.

The platform registers no type of its own and has no request form: an add-on or an installation's package registers its types, each with its form. Without any, the admin screens, quotes and the cart still work for the requests already stored.

## Adding a request type

A type implements `IgniterShop\Inquiries\Contracts\InquiryTypeInterface`; extending `Inquiries\Drivers\BaseInquiryType` leaves only what differs. Register it from the package's Registrar; the list is appended to the platform's:

```php
// src/Config/Registrar.php of the add-on
public static function Inquiries(): array
{
    return ['types' => [GiftWrapType::class]];
}
```

What a type decides:

- `key()`: what is stored in `inquiries.type` (`a-z`, `0-9`, `_`, at most 20 characters). Never change it once requests exist.
- `label()` and `badge()`: the name and the badge colour in the admin list and the e-mails.
- `product()` and `requiresProduct()`: which products a request may be for. Build the product with `Inquiries\Libraries\InquiryProducts::find()`, which returns the active product as `Inquiries\Data\InquiryProduct` (id, name, slug, image, its `InquiryVariant`s with price, lead time and whether it is sold only personalised), and return null for a product the type does not accept.
- `fields()`, `prepare()` and `rules()`: the form fields besides the shared ones (`InquiryRequests::FIELDS`: product, variant, quantity, note, contact), how they are normalised and their validation rules. A rule of a shared field replaces the shared one (a higher quantity, a required note).
- `details()`: what goes into the JSON column `inquiries.details`. A type needs no columns of its own.
- `keepsVariant()`: whether the chosen variant is stored, so the first quote in the admin starts from its price and lead time.
- `detailRows()`: what the request shows besides the product, variant, quantity and note, as `Inquiries\Data\InquiryDetail` rows. The admin detail, the e-mails and the customer's confirmation and quote pages render them; a `prominent` row is shown large in the admin, with its `hint` below.
- `summary()`, `lineLabel()` and `personalization()`: the line in the admin list, the start of the cart and order line description, and the text the order line is personalised with (`order_items.personalization`).
- `text()`: the type's own wording of a shared text. `BaseInquiryType` looks up `<textPrefix()>.<key>` first and falls back to `Inquiries.<key>`; this is how a type gets its own e-mail subjects, quote notice and errors (a gift wrap type with the prefix `GiftWrap` reads `GiftWrap.quote.noWithdrawal` from its own language file). The error for a product the type does not accept is `errors.product`, for a missing variant `errors.variant`; the cart line of a request without a product is named `lineName`.

The type brings its own form: a route, a controller and a view. The controller hands the posted form to `Inquiries\Services\InquiryRequests`, which validates it, checks the product, stores the photos, numbers and stores the request, queues the e-mails and fires `inquiry.submitted`:

```php
$inquiry = (new InquiryRequests())->submit(GiftWrapType::KEY, $post, $photoFiles, $userId, $ipAddress, $locale);
```

It throws `InquiryException` with translated messages per field. The abstract `Inquiries\Controllers\InquiryController` is the base of a type's form controller: it adds the form and submit actions, and `submitRequest($type, $formUrl, $sentRoute)` does the photo upload, the sending and the redirect to the confirmation page, whose route points at `sent/$1` (inherited by the subclass, it opens only for the visitor who sent the request). `contactDefaults()` prefills the contact of a signed-in customer and `privacyUrl()` links the privacy page. Rate limit the POST with the filter `inquiries-throttle`:

```php
// src/Config/Routes.php of the add-on
LocalisedRoutes::add($routes, static function (RouteCollection $routes, string $as): void {
    $routes->get('gift-wrap', '\Acme\GiftWrap\Controllers\GiftWrapController::form', ['as' => $as . 'gift-wrap']);
    $routes->post('gift-wrap', '\Acme\GiftWrap\Controllers\GiftWrapController::submit', ['as' => $as . 'gift-wrap-submit', 'filter' => 'inquiries-throttle']);
    $routes->get('gift-wrap/sent/([0-9A-HJKMNP-TV-Z]{26})', '\Acme\GiftWrap\Controllers\GiftWrapController::sent/$1', ['as' => $as . 'gift-wrap-sent']);
});
```

A call to action on the product page is a cell in a [page slot](slots.md#the-product-page), a page of its own in `sitemap.xml` a sitemap provider (`Shop::$sitemapProviders`), and the home page's second button can point at the form while Settings › Home page leaves its label empty (`Home::$heroSecondaryDefault`, see the [configuration reference](configuration.md#home)).

A request whose type is no longer registered (its add-on was removed) still opens in the admin and can be quoted, declined and ordered: `Inquiry::type()` returns `Inquiries\Drivers\UnknownInquiryType`, which shows the stored details as they are. No new request of it can be sent.

## Limits and retention

The public forms are anonymous, and every accepted request keeps its photos and queues e-mails, one of them to the address the visitor typed. Besides the per-IP rate limit of `inquiries-throttle` (`attemptsPerMinute`), `InquiryRequests` refuses a request over one of these budgets, counted from the stored requests, so clearing the cache does not reset them:

- `anonymousPerHour` and `anonymousPerDay`: requests from visitors who are not signed in, shop-wide, in the last hour and the last 24 hours (defaults 30 and 100)
- `perEmailPerDay`: requests with the same e-mail address in the last 24 hours, signed in or not (default 3)

The visitor then sees one neutral message (`Inquiries.errors.busy`, under the key `form`) and nothing is stored or sent. Set a limit to `null` to turn it off.

`inquiries:prune` (daily at 03:20, `IgniterShop\Core\Libraries\Schedule`) deletes the photos of requests that were never ordered: `closedPhotoDays` (default 30) after they were declined or expired, and `photoRetentionDays` (default 180) after they were received, whatever their status. The request stays in the admin, without its photos; ordered requests keep theirs. `null` turns either rule off.

All five values are editable under **Requests › Settings** (`admin/inquiries/settings`, `InquirySettings`, permissions `orders.manage` and `admin.settings`), stored with codeigniter4/settings. An empty field stores `null`, which turns that limit or rule off; a limit of 0 accepts no such request. The photo periods are at least one day there, so a slip cannot delete the photos of open requests at once. `InquiryRequests` and `InquiryService` read `Inquiries::current()`, the config with the stored values on top, so a change applies at once; the config and `.env` stay the defaults.

## Reading a request

`Inquiry::type()` returns the type, `Inquiry::detail('key')` one stored detail and `Inquiry::detailRows()` the rows to show. `service('inquiryTypes')` (`Inquiries\Libraries\InquiryTypeRegistry`) lists the registered types (`all()`, `has()`, `get()`, `find()`).

## Testing a type

`IgniterShop\Testing\Inquiries\InquiryFixtures` sends a request of any type with the contact filled in (`submitRequest($type, $input)`), quotes it (`quoteInquiry()`), moves its validity (`setValidUntil()`) and reloads it. Use it with `IgniterShop\Testing\DatabaseTestCase` and `CartFixtures` (for products). It registers `IgniterShop\Testing\Inquiries\SampleInquiryType` (key `sample`, one free-text field `size`) for every test that uses it; `submitInquiry()` and `quotedInquiry()` send a request of that type, for a test that needs a request of another type than its own.

## Configuration

`IgniterShop\Inquiries\Config\Inquiries`, see the [configuration reference](configuration.md#inquiries): the types, the number prefix, the quantity, photos, the rate limit of the public forms, the quote validity and production time. A type's own limits belong in its package's config.
