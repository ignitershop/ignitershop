# Withdrawals and complaints

The `Returns` domain gives the customer two forms, one to withdraw from the contract and one to complain about faulty goods, and gives the shop a list of each in the admin. It follows the EU consumer rules (a withdrawal period counted from delivery, an online withdrawal function, a confirmation on a durable medium) and names no country: the periods are config, the days of rest come from the shop's [calendar](working-days.md), and a [country pack](country-packs.md) adds the national wording.

## On the storefront

- **Entry.** The order page and the account's order list show the buttons (`Cells\OrderReturns`). On the order page the withdrawal button is a secondary button and the complaint link is left out until the order is shipped; from then on withdrawal is the primary button and the complaint link follows it. This only concerns what the order page offers: the complaint form itself is not blocked before shipping and still accepts a complaint reached through the `complaint` lookup page and its access e-mail. The forms open for the signed-in owner of the order, or after the visitor proved access in the session (`Libraries\OrderAccess`, valid for `accessLifetime`): through the signed link of the order page or the e-mails. Without it, a visitor enters the order number and e-mail at `withdrawal` or `complaint`: when they match, the signed link is e-mailed to the order's address (`ReturnsMailer` `access`), and the page answers the same whether they matched or not, so knowing a number and an e-mail neither opens an order nor tells that it exists. The signed-in owner goes straight to the form. Public POSTs are limited to `attemptsPerMinute` per IP address.
- **Withdrawal** (`withdrawal/{order}`): the customer picks the pieces to return, may give a reason, gives an IBAN when the refund cannot go back to the card or through the gateway, and confirms. The confirmation with the content and the time of receipt is e-mailed right away, the seller gets a copy.
- **Complaint** (`complaint/{order}`): the item, a description, the resolution the customer would like and optional photos (up to `photoMaxCount`, 5 by default; each is checked on its own and stored outside the web root, re-encoded as JPEG; one refused file refuses the whole form and nothing is kept). It gets a number (`R2026000001`) and a due date `complaintDays` after submission.

## The withdrawal period

`Libraries\WithdrawalWindow` decides when and for what a customer may withdraw:

- The period is `withdrawalDays` from delivery. Delivery is the day the order was completed, or else the day it was shipped plus `deliveryBufferDays` for the transit. Before shipping the period has not started and withdrawal is open.
- The deadline is the end of the last day. One that falls on a day of rest moves to the next working day of the shop's calendar, `service('workingDayCalendar')`: weekends with the platform's default, weekends and public holidays with a country pack.
- Lines made to the customer's specification (`order_items.is_made_to_measure`: made to measure, personalised through a quote) cannot be withdrawn from, and neither can pieces already in a withdrawal that was not rejected.

`Libraries\WithdrawalRefund` computes the refund: the withdrawn items as paid, plus the delivery cost the order paid when the withdrawal covers the whole order (`refundShippingOnFullWithdrawal`). In the admin a withdrawal goes `received` → `goods_received` → `refunded`, or `rejected` with a text for the customer; a paid order can be refunded through the gateway it was paid with.

## Configuration

`IgniterShop\Returns\Config\Returns`, overridable in `.env` with the prefix `returns.` or from a Registrar:

| Setting | Default | Meaning |
|---|---|---|
| `withdrawalDays` | 14 | days to withdraw, from delivery |
| `deliveryBufferDays` | 5 | days added to the shipped date when the order was never marked completed |
| `goodsReturnDays` | 14 | days to send the goods back, as the confirmation says |
| `refundDays` | 14 | days the seller has to refund, as the confirmation says |
| `complaintDays` | 30 | days to handle a complaint; sets its due date |
| `refundShippingOnFullWithdrawal` | `true` | a withdrawal from the whole order also refunds the delivery cost |
| `cardPaymentMethods` | `[]` | payment methods refunded to the card, so the form asks for no bank account |
| `accessLifetime` | 7200 | seconds a visitor who proved access may use the forms |
| `attemptsPerMinute` | 10 | POSTs per minute and IP address on the public forms |
| `mailQueue` | `emails` | queue of the e-mails (job `returns-mail`) |
| `perPage` | 25 | records per page in the admin lists |
| `photoPath`, `photoMaxCount`, `photoMaxBytes`, `photoMaxSide`, `photoMaxPixels`, `photoStoredSide`, `photoQuality` | | where and how complaint photos are stored; `photoMaxPixels` is 24 MP (about 100-120 MB once GD decodes it), and the photo is scaled down to `photoStoredSide` before it is turned upright or flattened |

The defaults are the periods of EU consumer law. The storefront and the e-mails take the numbers they mention from this config, so a shop that gives 30 days to withdraw only sets `returns.withdrawalDays = 30`. A country whose law differs sets the values from its pack's Registrar:

```php
public static function Returns(): array
{
    return ['complaintDays' => 14];
}
```

## Texts and national law

The domain's texts describe the rules without citing an act ("by law the right of withdrawal does not apply to them"), so they hold for a shop in any EU country. A country pack replaces single texts with the national wording and its citations, by shipping a language file of the same name with only those keys and listing its namespace in `Texts::$overrides`; see [Languages](languages.md#overriding-the-platforms-texts). The Slovak pack does so for `Returns.withdrawal.madeToMeasure` and, in the Inquiries domain, `Inquiries.quote.noWithdrawal`.

## Extension points

- **Calendar:** `IgniterShop\Core\Config\Calendar::$driver`, see [Working days](working-days.md).
- **Events:** `withdrawal.statusChanged` and `complaint.statusChanged` fire on every status change (the audit log listens).
- **Refunds:** go through the payment driver of the order (`OnlinePayments::refund`), see [Payments](payments.md#refunds).

## Photo uploads and PHP limits

A complaint takes up to `photoMaxCount` photos of `photoMaxBytes` each, so the default is a POST of about 50 MB. Set PHP to match: `post_max_size` of at least 52M, `upload_max_filesize` of at least 10M and `max_file_uploads` of at least 5. Over `post_max_size` PHP drops the whole request, and the customer sees the form-expired error, not a message about the photos. Run the `complaint_photos` migration in the same deploy as the code; until it has run, a complaint takes one photo and the admin reads it from `photo_path`.
