# Base data of a new shop

`php spark app:init` publishes the front-end assets, runs the migrations of every namespace (`migrate --all`) and ends by running the seeders listed in `IgniterShop\Core\Config\Install::$seeders`. They give a new shop what it cannot work without: a tax class, payment and shipping methods, and the legal pages the footer and the checkout link to. Every seeder only inserts what is missing and never overwrites an edit, so `app:init` can run on every deploy.

## What the platform seeds

The platform's seeders sit under named keys and assume no country:

| Key | Seeder | What a shop gets |
|---|---|---|
| `tax` | `IgniterShop\Tax\Database\Seeds\TaxClassSeeder` | One tax class, `standard`, at 0 %. Only while the shop has no tax class at all. |
| `payments` | `IgniterShop\Payments\Database\Seeds\PaymentMethodSeeder` | Bank transfer, and cash on delivery allowed with the courier |
| `shipping` | `IgniterShop\Shipping\Database\Seeds\ShippingMethodSeeder` | A flat-rate courier limited to the seller's country (Settings; every country while it is not set) and personal pickup |
| `legalPages` | `IgniterShop\Pages\Database\Seeds\LegalPagesSeeder` | Terms, privacy, complaints, withdrawal and contact as placeholders that name no country, law or authority |

Prices and fees of the seeded methods are plain numbers in minor units of the shop's currency; set them in the admin. The legal pages are placeholders, not legal advice: they are published outside production so the links work, and stay drafts in production until the shop's own texts are in.

Methods of a carrier or a payment gateway are not part of the platform, because which ones a shop uses depends on where it sells. Each comes with its [add-on](add-ons.md), whose Registrar adds a seeder under its own key (`'packeta'`, `'comgate'`) that creates its methods inactive; installing the add-on is enough for `app:init` to run it.

## Tax classes

Every product belongs to a tax class, and new products get the class with the code `standard`, so that class has to exist. A shop without a country pack starts with `standard` at 0 %: products can be created straight away and prices carry no tax.

A shop that charges tax sets its rates in the admin, at **Settings → VAT rates** (`admin/tax-classes`, see [Tax classes and rates](tax.md)): change the rate of `standard` from today and add the reduced classes it needs. While the seller is a VAT payer and every rate is 0 %, the dashboard says so. Rates can also come ready-made from a country pack, or from a seeder of the installation that extends the platform's and takes its place:

```php
namespace App\Database\Seeds;

use IgniterShop\Tax\Database\Seeds\TaxClassSeeder;

class TaxRates extends TaxClassSeeder
{
    protected function rates(): array
    {
        return [
            ['code' => self::STANDARD, 'name' => 'Tax.classes.standard', 'rate' => '20.00', 'valid_from' => '2024-01-01'],
            ['code' => 'reduced', 'name' => 'Tax.classes.reduced', 'rate' => '10.00', 'valid_from' => '2024-01-01'],
        ];
    }
}
```

`name` is a language key (the Tax domain has `standard`, `reduced` and `super_reduced`), `rate` a percentage with two decimals. A rate that changes is another row with the same `code` and a later `valid_from`; the seeder ends the rate before it the day before. The admin can change the seeded rates and names afterwards, and the seeder never overwrites that.

## Replacing and adding seeders

A Registrar, of a country pack or of the installation, changes the list in its `Install()` method. Arrays are merged with `array_merge()`, so a named key replaces the platform's seeder in its place and a value without a key is appended:

```php
public static function Install(): array
{
    return ['seeders' => [
        // instead of the platform's
        'tax'        => \App\Database\Seeds\TaxRates::class,
        'legalPages' => \App\Database\Seeds\LegalPages::class,
        // on top of the platform's
        \App\Database\Seeds\ShopDefaults::class,
        // an add-on's seeder this shop does not want
        'comgate' => '',
    ]];
}
```

- **A country pack** replaces `tax` with the country's rates and `legalPages` with placeholders that follow its law. Its legal pages seeder extends `LegalPagesSeeder` and returns its own texts from `pages()`, one page for each code in `LegalPagesSeeder::CODES`, because other domains look the pages up by those codes. Each page needs an English text: the seeder writes every language the shop supports, and one without its own text gets the English one.
- **An add-on** (a carrier, a gateway) adds its seeder under a key of its own, so it runs after the platform's, an installation that lists the same key does not run it twice, and an empty string under that key turns it off.
- **An installation** appends its own seeders.

The seeders run in the order of the list, the replaced ones in their original position; a seeder whose class does not exist is skipped. The platform's keyed seeders therefore always run first, in the order of the table above, and appended ones after them: a seeder that needs the platform's rows (a carrier's seeder that allows cash on delivery with its methods needs the payment methods) can rely on that, but appended seeders must not rely on each other's order, because Registrars are merged in Composer's order. A seeder added here must be safe to run again.
