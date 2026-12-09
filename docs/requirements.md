# Requirements

What a server needs to run a shop built on IgniterShop.

## PHP

- **PHP 8.4** or newer.
- Extensions, all required by `composer.json`: `ctype`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `mysqli`, `openssl`, `xmlwriter`. `json` is part of PHP itself.
- Optional: `zip` recognises uploaded Office and OpenDocument files by their content.
- Composer 2. No Node: the package ships its front-end libraries, and Tailwind runs as a checksum-verified standalone binary.

`mysqli` is the database driver. `openssl` backs CodeIgniter's encrypter, which encrypts stored secrets (the SMTP password of the mail settings, IBANs of withdrawals); set `encryption.key` in `.env`.

## Database

| Server | Version |
|---|---|
| MariaDB | 10.6 or newer (tested on 11.4) |
| MySQL | 8.0.21 or newer (`JSON_VALUE`; tested on 8.4 LTS) |

The test suite runs on both, MySQL with its default SQL mode (`ONLY_FULL_GROUP_BY` and strict mode). Use `utf8mb4` with a case-insensitive collation (`utf8mb4_general_ci`, `utf8mb4_unicode_ci` or MySQL's default `utf8mb4_0900_ai_ci`): searches rely on it.

The two differ in how they keep JSON. MariaDB's `JSON` columns are text and come back as written; MySQL's are a binary type that comes back normalised, with the keys of each object in its own order and its own spacing. The platform reads JSON by key and never compares the stored text, so both behave the same; a package that stores JSON should do the same (compare decoded values, find a key with `JSON_EXTRACT`, not with `LIKE` on the text). One visible difference: on MySQL the audit log lists the changed fields of an entry in that sorted order rather than in the order they were saved.

PostgreSQL, SQLite and SQL Server are not supported: migrations and queries use MySQL syntax and functions.

## Front-end libraries

Shipped inside the package (`resources/libraries`, with their versions, licences and sources in its `README.md`) and published to `public/assets/vendor` by `php spark publish`: htmx, Alpine.js (CSP build and the sort plugin), Tabler (the admin's CSS and JS, country flags, payment logos), Inter (the typeface of the admin and the default storefront theme) and the Tabler Icons the platform uses. A shop needs no extra Composer repository; for the full Tabler Icons set see [Building a shop](building-a-shop.md#the-full-tabler-icons-set-optional).

The storefront's CSS is built with the Tailwind CSS standalone binary, which the package installs as `vendor/bin/tailwind` (it downloads a pinned, checksum-verified release on first use; Linux and macOS, x64 and arm64). Until a shop builds its own, the package's prebuilt neutral CSS is published in its place.

## Other services

- An SMTP server or a mail provider for production e-mail; see [Mail](mail.md#defaults-per-environment).
- Cron running `php spark tasks:run` every minute for the scheduled jobs, and a queue worker (`php spark queue:work …`) for e-mails and other queued jobs.
