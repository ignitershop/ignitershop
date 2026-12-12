# Shipping carriers

The shop ships with any number of carriers side by side. A carrier is an [add-on](add-ons.md) (Packeta, later DPD, GLS, SPS, Slovak Post, …) that implements a few contracts of the core `Shipping` domain. Checkout, Cart and Orders only talk to those contracts, so adding a carrier never touches them.

## Pieces

| Where | What |
|---|---|
| `IgniterShop\Shipping\Contracts\CarrierInterface` | `code()` (stable, e.g. `packeta`), `name()` for screens, `supports(CarrierFeature)` |
| `IgniterShop\Shipping\Enums\CarrierFeature` | `PickupPoints`, `HomeDelivery`, `CashOnDelivery`, `Labels`, `Tracking`, `ManualTrackingNumber` |
| `IgniterShop\Shipping\Contracts\ShipmentProviderInterface` | `isConfigured()`, `createShipment(ShipmentRequest): Shipment`, `label(Shipment)` and `labels(list<Shipment>)` (PDF bytes), `status(Shipment): ShipmentStatusUpdate` |
| `IgniterShop\Shipping\Contracts\PickupPointProviderInterface` | `contentSecurityPolicy()`, `scripts()`, `picker(…)`, `validatePoint(…): PickupPoint` |
| `IgniterShop\Shipping\Contracts\CarrierDriverInterface` | a shipping driver names its carrier: `carrier(): string` |
| `IgniterShop\Shipping\Contracts\PickupPointDriverInterface` | a driver whose customer picks a pickup point of its carrier |
| `IgniterShop\Shipping\Data\*` | `ShipmentRequest` (the order's snapshot for the carrier), `Shipment`, `ShipmentStatusUpdate`, `PickupPoint` |
| `IgniterShop\Shipping\Enums\ShipmentStatus` | `created`, `in_transit`, `ready_for_pickup`, `delivered`, `returning`, `returned`, `cancelled`, `unknown`; `delivered`, `returned` and `cancelled` are final |
| `IgniterShop\Shipping\Libraries\CarrierRegistry` | the carriers of `Config\Shipping::$carriers`, by code |
| `IgniterShop\Orders\Services\Shipments` | creates, prints and syncs shipments of orders for every carrier; table `shipments` |

Every failure of a carrier is a `IgniterShop\Shipping\Exceptions\CarrierException` (or a subclass) whose message the staff may see; never put a credential into it. A point the carrier refuses is a `PickupPointException` with a message for the customer.

### What the core does with a carrier

- **Checkout.** Under a chosen method whose driver is a `PickupPointDriverInterface`, the checkout shows its own pickup point block (`IgniterShop\Checkout\Views\Shop\_pickup_point`: title, chosen point, errors) with the carrier's `picker()` inside. The picker posts the chosen point as `pickup[<field>]` strings to `POST checkout/pickup-point` (the checkout form around it carries the CSRF token) and swaps the closest `[data-pickup-point-picker]` element with the answer. The checkout passes the fields (simple keys, scalar values, trimmed and cut) to `validatePoint()` and stores the returned `PickupPoint` on the cart. Changing the shipping method drops the point; placing an order refuses a pickup method without a point of its carrier chosen for that method, and snapshots the point in `orders.pickup_point`.
- **Admin order detail.** One "Shipment" card (`IgniterShop\Orders\Cells\ShipmentCard`) for the carrier of the order's method: create the shipment (for `ManualTrackingNumber` carriers there is no form: the staff enter the number when they mark the order shipped, and the card shows a hint until then), the number with its tracking link, the status, cash on delivery, weight, "Download label" (`Labels`; it records `label_printed_at`, so the route has the `same-origin` filter) and "Refresh status" (`Tracking`, until final).
- **Shipments list.** `admin/orders/shipments` lists open orders of every carrier with their shipments, filters by carrier and shipment status (or "no shipment yet"), creates shipments and downloads labels for the selected orders; labels go in one PDF per carrier.
- **Sync.** `php spark shipments:sync` (hourly in `app/Config/Tasks.php`) asks `status()` for every open shipment (not final, created within `shipping.syncDays`, 60) of carriers that support `Tracking` and are configured. `in_transit` and `ready_for_pickup` move the order to *shipped*, `delivered` to *completed* (the start of the withdrawal period in Returns), stepping through the statuses in between; everything else leaves the order to the staff. The history note is "`<carrier name>`: `<status label>`".
- **Tracking.** A new shipment's tracking number and link become the order's tracking (shown on the order page and in the "shipped" e-mail).
- **Audit.** Every created shipment is logged as `order.shipment`.

### The manual carrier

`IgniterShop\Shipping\Drivers\ManualCarrier` (`manual`) needs no API. `FlatRate` methods (a courier) belong to it, so "DPD kuriér" or any other courier works before its carrier integration exists: create a FlatRate method, set its tracking link template (`https://…{number}`) in the admin, and on the order the staff type the tracking number when they mark it shipped (the shipment card only shows it). No labels, no status polling: its shipments are final at once, and the staff mark the order shipped and completed themselves. Personal pickup (`Pickup`) has no carrier and no card.

`orders.tracking_number` and `orders.tracking_url` stay what the customer sees (order page, "shipped" e-mail). A carrier's new shipment writes them; a manual shipment is kept in step with them: typing a tracking number on an order of the manual carrier (the "Parcel tracking" card, or marking it shipped) creates or updates its manual shipment, clearing the number removes it, and its status follows the order (shipped → in transit, completed → delivered, cancelled → cancelled). Shipments of carriers with an API are never changed from the order.

## Adding a carrier integration

1. **Domain.** `src/<Name>/` with its PSR-4 line in the package's `composer.json`; it builds on `IgniterShop\Shipping` and `IgniterShop\Orders` (and whatever else it uses). Settings in `Config/<Name>.php`, every property overridable in `.env`; credentials only in `.env`, never logged.
2. **Carrier class**, e.g. `Drivers/<Name>Carrier.php`, implementing `ShipmentProviderInterface` and, with pickup points, `PickupPointProviderInterface`. Constructor without arguments and without calls out (it is built on every request for the CSP); fetch the API client lazily, as a service the tests can replace (`Config/Services.php`).
   - `createShipment()` gets a `ShipmentRequest`: the method (`settings()` holds per-method options such as a carrier product id or a default weight), order number, locale, e-mail, phone, billing and shipping address, the `PickupPoint`, total, whether it is paid, the payment method code and the items' weights (`weightGrams($defaultPerPiece)`). Decide cash on delivery from the payment method and `isPaid` (a config list such as `<name>.cashOnDeliveryMethods`). Return a `Shipment` with the carrier's id, the tracking number and link, whether a label exists, COD, value, weight and anything else in `meta` (e.g. `display_number`, parcel numbers of a multi-parcel shipment).
   - `status()` maps the carrier's codes to `ShipmentStatus` (keep the mapping in one class, like Packeta's `StatusMap`) and returns the carrier's code and text too.
3. **Drivers.** One per kind of service, usually extending `FlatRate` and overriding `carrier()`, `label()` and its `CODE` constant (the code `shipping_methods.driver` stores, e.g. `mycarrier_pickup`; never change it once shops use it); a pickup point service also implements `PickupPointDriverInterface` and `requiresAddress(): false`. Hide a method whose carrier is not set up in `isAvailable()`.
4. **Registrar.** `Config/Registrar.php`:
   ```php
   public static function Shipping(): array
   {
       return [
           'drivers'  => [MyPickup::CODE => MyPickup::class, MyHome::CODE => MyHome::class],
           'carriers' => [MyCarrier::CODE => MyCarrier::class],
       ];
   }
   ```
   String keys are merged into `Config\Shipping`; never return anything else for other configs.
5. **Picker** (pickup points). A view under `Views/Shop/` with an Alpine component (CSP build, no inline JS) and its script under `public/assets/js/` returned by `scripts()`; the storefront bundle adds the scripts of every registered carrier (a missing file is logged and skipped). Load the carrier's map library only when the customer opens the picker. Post the point with `htmx.ajax('POST', url, {source, target: root.closest('[data-pickup-point-picker]'), swap: 'outerHTML', values})`. In `validatePoint()` check every field, ask the carrier where it can (its data wins over the browser's), and decide what an outage means (Packeta accepts a well-formed point).
6. **CSP.** `contentSecurityPolicy()` returns the origins of the widget by directive (`scriptSrc`, `connectSrc`, `frameSrc`, `imageSrc`, `styleSrc`). The app Registrar adds the origins of every registered carrier to the global policy; only plain `https://host[:port]` origins (optionally `*.` subdomain) are taken, keywords such as `'unsafe-inline'` are dropped.
7. **Seeder.** Creates the methods inactive, with prices, countries, weight limits and the tracking link template, and allows cash on delivery with them where the carrier collects it.
8. **Tests.** Replace the HTTP client with a fake (see the Packeta add-on's `tests/_support/FakePacketaHttp.php`), test the status mapping, the request the carrier gets, the picker and point validation. `tests/_support/Shipping/FakeCarrier.php` is a minimal carrier implementing both contracts for tests of the core.
9. **Local mock.** For trying the domain in a browser without the real API, run a small mock of the carrier's endpoints (see the Packeta add-on's `tools/mock/`) and point the carrier's API URL setting to it in `.env`; never ship the mock's URL as a default.
10. **Docs.** `docs/<carrier>.md`: what it does, configuration, setup, CSP origins.

## Shipping details for search engines

The product page's JSON-LD carries `shippingDetails` (schema.org `OfferShippingDetails`) on each offer, but only what is true for every buyer; whatever is unknown is left out. `ShippingService::fixedRates()` lists the methods that qualify, `Shop\ViewModels\ShippingDetailsJsonLd` builds the markup.

- Only active methods of the built-in `flat_rate` driver count (the exact class: a carrier driver extending it may price or restrict differently, a pickup does not ship) and only without a minimum or maximum order value or a weight limit, as those make the price depend on the cart.
- Destination: the method's countries, or the seller's country (Settings › Seller) when it ships anywhere (without one that method is left out), and only countries the checkout offers (`Core\Libraries\OfferedCountries`, the rule behind `CheckoutCountries`: `Config\Checkout::$countries`, else the seller's country, else every country). Per country the cheapest method wins and countries with the same price share one block.
- The rate is the method's gross price in the shop currency, `0` when one piece of the offer already reaches the free-shipping threshold. A threshold that needs several pieces is not expressed, as Google has no markup for it.
- `deliveryTime.handlingTime` is 1 to N days (counted from the next working day), N being counted as the order page counts it: the variant's own lead time for made-to-order goods, else Orders › Settings "We dispatch within" (also for goods in stock). Backorder, out of stock and personalised variants get none, and there is no `transitTime` as none is stored (Google only recommends it). Without a dispatch time there is no `deliveryTime`, and Google lists `deliveryTime` as required for the shipping enhancement, so such a shop sends valid markup that may not qualify for it.

## Data

- `shipments`: `order_id` (one shipment per order), `carrier`, `shipping_method_code`, `carrier_shipment_id`, `tracking_number`, `tracking_url`, `status` (normalised), `raw_status_code`, `raw_status_text`, `status_at`, `is_final`, `synced_at`, `cod_gross`, `value_gross`, `weight_g`, `label_available`, `label_printed_at`, `meta` (JSON), `created_by`, timestamps.
- `carts.pickup_point` and `orders.pickup_point`: `PickupPoint::toArray()` (`carrier`, `id`, `type` (`point`, `box`, `partner`), `name`, `street`, `city`, `zip`, `country_code`, `meta`); the cart also keeps the `shipping_method_code` the point was chosen for.
