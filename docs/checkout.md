# Checkout countries

The checkout and the customer's address book offer the same countries, decided in one place: `IgniterShop\Checkout\Libraries\CheckoutCountries`. Nothing in the core assumes a country; the shop's home country is the seller's country from Settings › Company details (`Seller.countryCode`, see [Seller settings](seller-settings.md)).

## Which countries are offered

| `checkout.countries` | Seller's country | Offered |
|---|---|---|
| set | any | the configured list, in that order |
| empty | set | the seller's country only |
| empty | empty | every country (ISO 3166-1), sorted by name in the visitor's language |

A country that is already on the cart or on a saved address stays selectable even when the shop no longer offers it.

## Which one is preselected

1. `checkout.defaultCountry` when set;
2. else the seller's country, when it is among the offered ones;
3. else the only offered country;
4. else none: the select starts with "Choose a country" and the country is required.

A freshly installed shop without seller details therefore works: it offers every country and the customer picks one. Fill in the seller's country, or set `checkout.countries`, before opening the shop.

Country names come from PHP's intl (`Locale::getDisplayRegion`) in the visitor's language, so no country list is kept in language files.

## What follows the chosen country

- the postal code check and its browser pattern (`Config\Customers::$postalCodePatterns`),
- the company, tax and VAT id checks, placeholders and messages ([Customers](customers.md)): the page carries the formats of all offered countries and `shop-ui.js` swaps them when the billing country changes,
- shipping methods limited to countries (Shipping domain).

## Configuration

`IgniterShop\Checkout\Config\Checkout`, overridable in `.env` with the prefix `checkout.` or from the installation's Registrar:

| Key | Default | Meaning |
|---|---|---|
| `countries` | `[]` | countries offered in address forms, in this order; empty = see above |
| `defaultCountry` | `''` | preselected country; empty = see above |
| `termsPageCode` | `terms` | page whose published version the customer accepts |
| `infoPageCodes` | `['privacy', 'withdrawal', 'complaints']` | pages linked below the terms checkbox for information, in this order; unpublished ones are left out |
| `attemptsPerMinute` | 10 | order attempts per IP address |
| `updatesPerMinute` | 30 | background POSTs of the form (`checkout/methods`, `checkout/pickup-point`, `checkout/contact`) per IP address, each route counted on its own |
| `onlinePaymentLogos`, `paymentIcons` | – | logos and icons of the payment methods |

```php
// app/Config/Registrar.php
public static function Checkout(): array
{
    return ['countries' => ['SK', 'CZ']];
}
```
