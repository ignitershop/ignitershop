# Customers and business identifiers

The `Customers` domain keeps the customer records and their saved addresses, and owns the rules every form in the platform uses for a party's data: country codes, postal codes and the three business identifiers.

## Guest and account customers

A customer record with `user_id` is linked to an account; one without is a guest. Every order points at a customer (`orders.customer_id`), and a signed-in order also carries the account (`orders.user_id`).

- **Signed in:** the order goes to the account's own customer (`CustomerModel::findByUserId()`, or the guest customer of the account's verified e-mail, linked on the spot by `CustomerService::linkUser()`, except for a staff account, which is never linked to a guest customer).
- **Guest:** the order goes to the guest customer of the typed e-mail (`CustomerService::findOrCreateGuestForEmail()`), created when there is none. A customer linked to an account is never picked by the typed e-mail: anyone can type someone else's address, and the order would then appear in that account and open its withdrawal and complaint flows. When the e-mail belongs to an account's customer, the guest order gets a separate guest customer with the same e-mail, so `customers.email` is not unique (it has an index, no unique key). The checkout shows every guest the same "Have an account? Sign in" link and never says whether an e-mail has an account.

What still treats both records as one person:

- **Discount limits** per customer and "first order only" count orders by `orders.email` or `orders.user_id` (`Discounts\Services\DiscountUsage`), so guest and account orders of the same e-mail count together.
- **Erasure:** deleting an account (`Account\Services\AccountDeletion`) anonymises the customers linked to it and every live guest customer with the account's verified e-mail.
- **Staff edit:** an unchanged e-mail is kept even when another customer shares it; a changed one must not be used by another live customer.

**Staff have no customer account.** A signed-in user who may open the admin (a superadmin or an admin) has their own profile at `admin/profile` instead: the sign-in e-mail and role, the latest sign-ins and a password change that asks for the current password. The storefront menus offer them the admin and the profile, and `account*` (and `/wishlist`, which leads into the account) sends them to the profile with a note, so an old bookmark or e-mail link still lands somewhere sensible. The order pages (`account/orders*`) stay reachable, but a staff member gets no customer record from them (`CustomerService::linkUser()` and the account area skip staff; a record linked earlier stays), so the list is empty and an order is a 404 without one. Signing in with a staff account never merges a guest cart or wishlist into it, and the guest cart cookie is forgotten. The checkout (`checkout*`) turns staff back to the cart with a note (`staff-checkout` filter), and `OrderPlacementService::place()` refuses a staff user as a backstop; adding to the cart still works. "Staff" is one test everywhere, `Core\Libraries\StaffAccount::is()`: a user who may open the admin (`admin.access`), whichever group gives it. A staff member's GDPR export goes through `admin/customers/{id}/export`, like any customer's. A staff member who also wants to shop uses a separate customer account with another e-mail address, which keeps orders, consents and the audit trail apart.

## Business identifiers

A company has up to three identifiers, stored in English-named columns everywhere (`customers`, `orders`, invoice snapshots, the seller settings):

| Field | Meaning | Slovak label (language file) |
|---|---|---|
| `company_id` | company registration number | IČO |
| `tax_id` | tax identification number | DIČ |
| `vat_id` | VAT identification number | IČ DPH |

What they look like depends on the country of the party, so the core knows no national format. `IgniterShop\Customers\Contracts\BusinessIdFormatInterface` describes one country's format:

```php
interface BusinessIdFormatInterface
{
    public function isValid(BusinessIdType $type, string $value): bool;
    public function pattern(BusinessIdType $type): ?string;  // HTML pattern attribute, null = none
    public function example(BusinessIdType $type): string;   // placeholder
    public function message(BusinessIdType $type): string;   // translated error
}
```

`Libraries\BusinessIdFormats::for($countryCode)` returns the format registered for the country in `Config\Customers::$businessIdFormats`, or `GenericBusinessIdFormat`:

- company and tax id: 2 to 20 letters and digits; spaces, dots, slashes and hyphens may separate them;
- VAT id of an EU member state: the state's prefix (`EL` for Greece) and 2 to 12 letters and digits, e.g. `DE123456789`;
- VAT id elsewhere, or when the country is not known: the same loose check as the other two.

### Adding a country

A country pack (or an installation) writes a class and registers it from its Registrar:

```php
public static function Customers(): array
{
    return [
        'businessIdFormats'  => ['SK' => SlovakBusinessIdFormat::class],
        'postalCodePatterns' => ['SK' => '\d{3} ?\d{2}'],
    ];
}
```

The class has a constructor without required arguments and returns its messages with `lang()` from its own language files, in every locale of the shop.

### Where they are checked

The validation rules `valid_company_id`, `valid_tax_id` and `valid_vat_id` take the name of the field that holds the party's country, like `valid_zip` does: `valid_vat_id[billing_country_code]`. The rule sets the error message of the country's format itself.

| Form | Country used |
|---|---|
| Checkout | the billing country on the form. The page also carries every offered country's patterns, examples and messages (`CheckoutForm::businessIds()`), so the browser checks and hints follow the country the customer picks. |
| Account profile, admin customer edit | the customer's billing country: the default billing address, else the oldest one (`CustomerService::billingCountry()`). A customer without a billing address gets the generic check. |
| Admin order contact | the order's billing country on the form |
| Seller settings | the seller's country on the form |
| `CustomerModel` | the virtual key `billing_country_code` (`CustomerModel::COUNTRY_FIELD`) in the row; the services add it and the model drops it before writing |

## Postal codes

`valid_zip[country_field]` checks the postal code against `Config\Customers::$postalCodePatterns[<country>]`: a regular expression for the whole value without delimiters and anchors, so the same string works in PHP and in the browser's `pattern`. Browsers compile `pattern` with the `v` flag, which is stricter than PHP inside a character class: escape a literal `-` there (`[A-Z0-9 \-]`), as well as `( ) [ ] { } / | \`, or the browser ignores the pattern. Escaping a character that needs no escape is an error under `v` too (`\-` outside a class, `\_`, `\ `), so escape `-` only inside a class. A country without a pattern gets a loose check (1 to 10 letters, digits, spaces and hyphens, starting and ending with a letter or digit).

## Countries

`valid_country_code` accepts any ISO 3166-1 alpha-2 code. Which countries a shop offers and which one is preselected is the checkout's decision: see [Checkout](checkout.md). `customer_addresses.country_code` has no database default; an address always says its country.

## Configuration

`IgniterShop\Customers\Config\Customers`:

| Key | Default | Meaning |
|---|---|---|
| `perPage` | 25 | customers per page in the admin list |
| `listColumns` | `[]` | columns other domains add to the admin list: classes implementing `Contracts\CustomerListColumnsInterface`, each a class name or `['class' => …, 'order' => 10]` |
| `businessIdFormats` | `[]` | country code => class implementing `BusinessIdFormatInterface` |
| `postalCodePatterns` | `[]` | country code => regular expression of the postal code |

## Admin screens and other domains

Customers is a base domain: Orders, Account and the rest build on it, so the admin customer screens (`admin/customers`, `customers.manage`) name no other domain. The others add to them:

- **List columns:** a class implementing `IgniterShop\Customers\Contracts\CustomerListColumnsInterface` returns its headers and, once per page, the values for every customer on it. Orders adds the order count and the revenue.
- **Detail:** the [page slots](slots.md) `customers.admin.actions`, `customers.admin.consents` and `customers.admin.show`. Orders adds the orders and the accepted terms, Invoices the invoices, Returns the withdrawals and complaints (all from `IgniterShop\Orders\Services\CustomerOrders`: the orders placed under the customer or by the linked account).
- **GDPR export and erasure:** the routes `admin/customers/{id}/export` and `admin/customers/{id}/anonymise` belong to Account (`Account\Controllers\Admin\CustomerPrivacyController`), next to the export and account deletion the customer uses themselves; Account adds their buttons to the detail. The export is audited, so its route has the `same-origin` filter: a link on another site cannot record an export in a staff member's name. A staff account cannot delete itself there; another administrator deactivates it under Staff. `CustomerService::anonymise()` fires `customer.erased` (customer id, former e-mail) inside its transaction, so other domains erase what they keep about the person: Cart clears the contact on their carts, Reviews anonymises their reviews.
- **Seller form:** Customers registers `Libraries\SellerBusinessIdExamples` in `IgniterShop\Settings\Config\SellerForm`, so the seller settings show the business id placeholders of the seller's country without Settings depending on Customers.

