# Seller settings

The `Settings` domain keeps the seller's details: company name, business identifiers, address, contacts and bank account. Superadmins edit them in Settings › Company details (`admin/settings`, permission `admin.settings`); they are stored with codeigniter4/settings and read with `setting('Seller.<property>')` or `IgniterShop\Settings\Services\SellerSettings`. `IgniterShop\Settings\Config\Seller` only holds the defaults, all empty, which an installation may preset from its Registrar or `.env` (prefix `seller.`).

## The home country

The seller's country (`Seller.countryCode`, ISO 3166-1 alpha-2) is the shop's home country. `SellerSettings::homeCountry()` returns it, or an empty string while the seller details are not filled in. The core has no other notion of "our country":

| Where | With a home country | Without one |
|---|---|---|
| [Checkout and address book](checkout.md) | offered and preselected, unless `checkout.countries` / `checkout.defaultCountry` say otherwise | every country is offered, none preselected |
| Seller's business ids | checked in the format of that country ([Customers](customers.md)) | generic check |
| The Comgate [add-on](add-ons.md) | `country` of the payment, unless `comgate.country` is set | `ALL` |
| The Packeta [add-on](add-ons.md) | the widget's countries, unless the method or `packeta.defaultCountries` set them | not limited |

An installation that knows its country presets it, so a fresh database already behaves like the finished shop:

```php
// app/Config/Registrar.php
public static function Seller(): array
{
    return ['countryCode' => 'SK'];
}
```

## Validation

The form checks the country code, the postal code and the three business identifiers against the country chosen on the same form (`valid_company_id[countryCode]`, …), so the placeholders and error messages are those of the seller's country. The IBAN and BIC checks are international.
