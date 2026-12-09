# Tax classes and rates

The Tax domain (`IgniterShop\Tax`) holds the shop's tax classes with their dated rates, answers which rate applies on a day, and does the VAT arithmetic. The admin manages the classes at **Settings → VAT rates** (`admin/tax-classes`).

## Classes and dated rates

A tax class is a `code` (`standard`, `reduced`, …). The table `tax_classes` has one row per *dated rate* of a class:

| Column | Meaning |
|---|---|
| `code` | the class; every row with the same code belongs to it |
| `name` | a language key (`Tax.classes.standard`) for seeded classes, a plain name for a class made in the admin |
| `rate` | percent, `DECIMAL(5,2)`, for example `23.00` |
| `valid_from` | the first day of the rate |
| `valid_to` | the last day, inclusive; `NULL` while the rate has no end |

`(code, valid_from)` is unique, and the rates of one class never overlap.

- **A product points at a row** (`products.tax_class_id`), but it pays the rate of that row's class in force on the day: `TaxService::rateFor($taxClassId, $on)`. A change of rate therefore touches no product.
- **Orders and invoices keep the rate itself** (`order_items.vat_rate`, the invoice snapshot) and no reference to a class. Nothing done to a class later changes them.
- **A rate is a string, never a float.** `VatCalculator` turns `"23.00"` into hundredths of a percent (2300) and calculates in integers; `VatCalculator::normaliseRate()` turns what an admin types (`20`, `5,5`) into the stored form (`20.00`, `5.50`) from its digits.
- **Whether VAT is charged at all** is not decided here: `IgniterShop\Settings\Services\VatMode` says whether the seller is a VAT payer (a VAT ID in Settings). A non-payer's carts and orders carry no VAT whatever the rates are, and the admin screen says so.

## The admin screen

For staff with the permission `admin.settings`, like the shipping and payment methods. Every change is in the audit log (subject `tax_class`).

- **List:** each class with its name, code, the rate in force today and the changes planned.
- **New class:** a name (one field per enabled language, the default one required) and a rate. Under *Advanced*: the code, made from the name when left empty (`Knihy a časopisy` → `knihy_a_casopisy`) and fixed afterwards, and the first day of the rate, today unless an earlier day is given. The first rate never starts in the future, so a class always has a rate in force and a cart with one of its products can be priced.
- **Change the rate:** a new rate from a day on, today or later. The period that day falls into is closed the day before (`valid_to`) and a new row is opened; a rate that is or was in force is never edited, because orders, invoices and the price history were made with it. A change put before a planned one ends the day before that one starts.
- **Planned rates:** a rate that has not started yet can be corrected (another rate, another first day between the rates around it) or removed; the rate before it then follows the new first day, or goes on.
- **Names:** per enabled language. A seeded class keeps following the language files until a name is typed for a language; emptying it goes back.
- **Delete:** only a class no product and no price quote points at, and never `standard`, which new products and imports use. The domain does not know who uses it, so it asks the database: every foreign key on `tax_classes.id` counts (`TaxClassUsage`), also one a domain of the installation adds.

The rates part of a class page works in place: its forms post with htmx and get the rates card back, with a full page as the answer without JavaScript.

### Rules the server checks

| Rule | Message key (`Tax.…`) |
|---|---|
| rate is 0–100 with at most two decimals (`.` or `,`) | `validation.rate` |
| code: lowercase letters, digits, `_`, starts with a letter, at most 32 characters, not `new`, not used yet | `validation.code`, `admin.validation.codeTaken` |
| the first rate of a class starts today or earlier | `admin.validation.firstInFuture` |
| a change of rate starts today or later | `admin.validation.past` |
| no two rates of a class start on the same day | `admin.validation.takenToday`, `takenUpcoming` |
| the new rate differs from the one in force that day | `admin.validation.sameRate` |
| a corrected first day stays between the rates around it | `admin.validation.order` |
| only a rate that has not started is corrected or removed | `admin.validation.notUpcoming` |
| the rates of a class do not overlap afterwards | `admin.validation.overlap` |

The date logic lives in `IgniterShop\Tax\Libraries\RateSchedule`: it reads and writes nothing and returns a `RatePlan` (rows to update, a row to insert, a row to delete) that `TaxClassAdmin` writes in one transaction.

### Dashboard notice

A shop without a country pack starts with `standard` at 0 % (see [Base data of a new shop](install-data.md)). When the seller is a VAT payer and every class is at 0 % today, the dashboard tells staff with `admin.settings` to set the rates and links to the screen (`ZeroRatesNotice`).

## Choosing a class elsewhere

`TaxClassModel::offered()` returns one row per class, the one in force today, with the names loaded; the product form and the price quote use it. `offeredId($id)` maps any row of a class to the offered one, so a form preselects a product's class whichever row it points at. Offering the row in force keeps planned rates free of references, so they can still be removed.

`TaxClass::getLabel($locale)` gives the name: the one typed in the admin for the language, else the seeded language key in that language, else the name in the shop's default language.

## How a country pack seeds rates

A pack (or an installation) extends `IgniterShop\Tax\Database\Seeds\TaxClassSeeder`, returns its rows from `rates()` and puts the class under the key `tax` of `Install::$seeders`; see [Base data of a new shop](install-data.md) and [Country packs](country-packs.md). The seeder only inserts rows that are missing, by `(code, valid_from)`:

- a rate changed in the admin stays as it is, because the seeded row still exists (closed, not deleted);
- a seeded class deleted in the admin comes back with the next `php spark app:init`;
- when the law changes a rate, the pack adds a row with the new `valid_from`; the seeder ends the rate still open before it the day before, as the admin does. A shop that planned the same change in the admin already has that row, and the seeder leaves it alone.

## Not covered

Rates by destination country (tax zones, OSS) are a later roadmap item. A class has one rate per day, wherever the order goes.
