# Payments

Payment methods are rows in `payment_methods` (admin: **Administrácia → Platby**), each with a driver from the registry `IgniterShop\Payments\Config\Payments::$drivers` (code => class). The `driver` column stores the driver's code, never its class name, so a driver class can move or a domain become its own package without touching any shop's data. A domain or an installation adds its drivers through its own Registrar (`Payments()` returning `['drivers' => [MyGateway::CODE => MyGateway::class]]`), the way the Comgate [add-on](add-ons.md) does.

| Code | Driver | Domain | Kind |
|---|---|---|---|
| `bank_transfer` | `BankTransfer` | Payments | offline: account details, variable symbol, a [payment QR code](#payment-qr-codes) when a provider is installed |
| `cash_on_delivery` | `CashOnDelivery` | Payments | offline: the courier collects the money |
| `comgate` | `IgniterShop\Comgate\Drivers\Comgate` | the add-on `ignitershop/comgate` | online gateway, see [Add-ons](add-ons.md) |

## Driver contract

`IgniterShop\Payments\Contracts\PaymentDriverInterface` (every driver):

- a `CODE` constant (by convention): its code in the registry and in `payment_methods.driver`; lowercase letters, digits, `_` and `-`, at most 50 characters. Never change it once shops use it.
- `label(): string`: its name in the admin, already translated.

- `start(PaymentMethod, PaymentContext): PaymentInstruction`: runs while the order is placed, inside the placing transaction, so it never calls the network. Offline drivers return the instructions shown on the order page and in the e-mail.
- `feeGross(PaymentMethod): int`: the fee added to the order, in cents.
- `isOnline()`, `supportsRefund()`.
- `requiresPrepayment(): bool`: whether the customer pays before the goods are sent (bank transfer and gateways: true; cash on delivery: false). Orders with such a method that stay pending and unpaid are cancelled after `Orders::$unpaidOrderLifetime` days (see [Order management](order-management.md#unpaid-orders)); return false for a method whose money is collected later.

`IgniterShop\Payments\Contracts\ConfigurablePaymentDriverInterface` is optional, for a driver that needs something before it can take payments: `isConfigured(): bool`. A method whose driver is not configured is left out of the cart and the checkout, a cart that still holds it pays no fee for it and cannot be placed, and `PaymentService::start()` refuses it with `UnknownPaymentMethodException`. Orders already placed keep their payment instructions. A driver that needs nothing (cash on delivery) does not implement it.

`BankTransfer` implements it: it is configured when `Seller.iban` (Settings) or `payments.bankIban` (`.env`) is not empty, and `bankIban` is empty by default. **A shop that never set an IBAN therefore does not offer bank transfer** until it does; while the method is active and has no account, the admin dashboard shows a notice (`Libraries\BankAccountNotice`) linking to the settings.

`IgniterShop\Payments\Contracts\OnlinePaymentDriverInterface` (gateways) extends it, so an unconfigured gateway (credentials missing) is not offered at checkout, and adds:

| Method | What it does |
|---|---|
| `createPayment(PaymentMethod, PaymentContext): GatewayPayment` | Creates the payment at the gateway: its transaction id, the https URL to send the customer to, the reference (variable symbol), amount and currency. |
| `verifyNotification(GatewayNotification): string` | Proves a notification comes from the gateway (signature, or sender address and credentials) and returns the transaction id it names. Throws `NotificationRejectedException` otherwise. |
| `fetchStatus(string $externalId): GatewayPaymentStatus` | The authoritative state from the gateway: `GatewayStatus` (pending, authorized, paid, cancelled), the raw status, amount, currency, reference, instrument, test flag. |
| `refund(string $externalId, int $amount, string $currency, string $reference): void` | Returns all or part of a paid payment. |

Network and API errors are `GatewayException`; messages never contain credentials. When the gateway may have carried out the request anyway (a timeout, a lost connection, a 5xx, or a 408 or 429 without the gateway's own answer, which a proxy in between may return after forwarding the request), the driver throws its subclass `GatewayOutcomeUnknownException`, so a refund is not treated as refused (see "Refunds"). A driver must have a constructor without required arguments (`PaymentDriverFactory` looks the stored code up in the registry and builds the class; an unknown code or a class that is not a driver is refused); take dependencies from config and services, so tests can inject fakes (`Services::injectMock()`).

`PaymentContext` carries the order's public id, number, amount in cents, currency, e-mail, locale, return URL, billing name and country. A gateway driver refuses (`GatewayException`) a currency it is not set up for.

## Payment QR codes

A bank transfer can carry a QR code the customer scans in a banking app, which pre-fills the transfer. The text of such a code is a national or regional standard, so the platform ships none: `Payments::$qrProviders` is empty and no QR code is shown anywhere. A country pack (or the installation) adds its standard, and the code then appears in three places, all for a payment that is still awaited:

- the order page (inline SVG, no style attributes, so the CSP needs no exception),
- the order confirmation e-mail (PNG attached inline, `cid:`),
- the PDF of an unpaid invoice whose payment method is in `Invoices::$paymentQrMethods` (`['bank_transfer']` by default; an empty list turns it off on invoices).

| Class (`IgniterShop\Payments\…`) | Role |
|---|---|
| `Contracts\PaymentQrProviderInterface` | one QR standard: `supports()`, `payload()`, `label()`, `caption()` |
| `Data\PaymentQrRequest` | the transfer: IBAN and BIC (normalised to electronic form), amount in minor units, currency, reference (variable symbol), beneficiary, note |
| `Libraries\PaymentQrCodes` | `for(PaymentQrRequest, $locale): ?PaymentQr`, from the first provider in the list that supports the request |
| `Data\PaymentQr` | payload, label, caption and the provider's class; `svg($class)` and `png($size)` |
| `Libraries\QrImage` | draws any text as a QR code (endroid/qr-code); the PNG needs ext-gd, without it the e-mail and the invoice have no code |

Other domains call only `PaymentQrCodes`. Orders does it in `PaymentInstructions::present()` (the note is `Payments.paymentQr.note`, "Order {number}"), Invoices in `InvoicePdf::paymentQr()` (note `Invoices.pdf.paymentQrNote`). The request carries the currency of the order or invoice.

### Adding a QR standard

1. A class implementing `PaymentQrProviderInterface`, with a constructor without required arguments:
    - `supports()` says whether the standard can express the payment (country of the IBAN via `ibanCountry()`, currency, amount limits) and never throws. A request without an IBAN, a positive amount or a currency never reaches a provider.
    - `payload()` returns the text of the code. It must not call the network.
    - `label($locale)` is the accessible name of the image and `caption($locale)` the line shown next to it, from the provider's own language files, in every locale the pack supports.
2. Append it in the pack's Registrar. Lists are appended, so several packs can each add theirs:

    ```php
    public static function Payments(): array
    {
        return ['qrProviders' => [MyQrStandard::class]];
    }
    ```

3. Order matters when two providers support the same payment: the first one wins. An installation that wants its own order sets the whole list in its `app/Config/Registrar.php` or in a config class of its own.
4. Tests decode the payload and compare it with known answers of a reference implementation; the platform's tests use a fake provider (`Tests\Support\Payments\FakePaymentQrProvider`).

The Slovak pack's `IgniterShop\Slovakia\Payments\PayBySquare` (PAY by square) is the reference.

## Online payments of an order

`IgniterShop\Orders\Services\OnlinePayments` runs the flow for any online driver; nothing in it is specific to one provider.

- **`payment_transactions`**: one row per payment attempt and per refund: order, payment method code, driver code, the gateway's transaction id (`external_id`), our reference, amount in cents, currency, our status (pending, paid, cancelled, refunded, failed), the provider's raw status, the instrument, timestamps (`paid_at`, `refunded_at`, `checked_at`), and for refunds the parent payment, the staff member and a note. The order-level `payments` row and `orders.payment_status` keep working as before.
- **Start / retry**: `begin()` after checkout and from the order page's **Zaplatiť online** button (`POST orders/{ULID}/pay`, a signed form). A pending payment is resumed rather than duplicated; the order row is locked while a new one is created, so two requests at once cannot create two gateway payments.
- **Notification**: `POST payments/notify/{method code}`. CSRF is skipped for `payments/notify/*` in the app Registrar; the driver verifies the sender instead. Answers 403 for a rejected notification, 503 when the status cannot be fetched (the gateway retries), 200 otherwise. Rate limit and body size: `Orders::$notificationsPerMinute`, `Orders::$notificationMaxBytes`.
- **Return**: `GET payments/return/{ULID}` fetches the status and never reads its query parameters.
- **Paid** (`sync()`): only from the fetched status, only when amount, currency (the gateway's, the transaction's and the order's), reference and order total match, and only once per transaction (a conditional update). The order is marked paid through `OrderStatus`, which fires `order.paymentStatusChanged`; Invoices (and any integration listening to it, such as the Slovak pack's KROS sync) react to it exactly as to a bank transfer marked paid. A second paid payment of an already paid (or cancelled) order is logged as critical, to be refunded by hand in the admin.
- **CSP**: a plain (non-htmx) form that ends in a redirect to the gateway needs the gateway origin in `form-action`. A driver names it by also implementing `IgniterShop\Core\Contracts\ContentSecurityPolicyProviderInterface` (`['formAction' => ['https://pay.example.com']]`); `Payments\Libraries\GatewayContentSecurity` adds the origins of every registered driver that does ([Layout extensions](layout-extensions.md)).

## Refunds

Staff with `orders.manage` refund in the admin: on the order detail (any paid online transaction), and on a withdrawal or a complaint (the payment that paid the order; the withdrawal pre-fills the value of the withdrawn items). Each refund:

1. reserves the amount in `payment_transactions` (pending) with the order row locked, so two clicks cannot refund the same money twice;
2. calls the driver's `refund()`; a refusal marks the row failed with the error and shows a message;
3. marks it refunded, fires `order.refunded` (Order, the refund row, user id) and writes the audit log (`order.refund`).

When the gateway does not say whether it refunded (`GatewayOutcomeUnknownException`), the row stays pending with the error, so its amount stays reserved and a retry cannot refund it a second time; the error is logged as critical and staff are told to check the gateway. The order detail then shows the refund with two buttons: **refunded** (it counts like any refund: `order.refunded`, the order may become refunded) or **not refunded** (failed; the amount can be refunded again). Settling fires `order.refundResolved` (Order, the refund row, user id) and writes the audit log (`order.refundResolved`). A pending refund without an error can be settled only after `PaymentTransaction::REFUND_ANSWER_SECONDS` (a request that never finished), never while it may still be waiting for the gateway.

Once nothing is left of the payment that paid the order, the order's payment status becomes **refunded**, and the Invoices domain issues the credit note for the whole invoice, as it does for any refunded order. **A partial refund issues no credit note yet**; it is only recorded (open question for the accountant).

Withdrawals of orders paid through a gateway that refunds do not ask the customer for an IBAN.

## Adding a gateway

1. A domain with a driver implementing `OnlinePaymentDriverInterface`, a config class read from `.env`, and its Registrar adding the driver to `Payments::$drivers` under its `CODE`.
2. A seeder for an inactive payment method using the driver.
3. Its notification URL is `payments/notify/<method code>`; add the gateway's origin to `form-action` in the app Registrar.
4. Tests with a fake HTTP layer; never call the real gateway.
