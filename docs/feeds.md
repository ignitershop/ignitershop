# Product feeds

The `Feeds` domain publishes the catalog as XML feeds for comparison and shopping sites: out of the box Google Merchant Center (also read by Meta for Facebook and Instagram shops). Each feed format is a driver, so a country pack, an add-on or an installation can add another one without touching the domain (the Slovak pack adds Heureka).

## What goes in

`IgniterShop\Feeds\Libraries\FeedItemSource` reads the catalog in batches of products (`feeds.batchSize`) and yields one `FeedItem` per variant, so a large catalog never sits in memory:

- **Products:** active and not deleted, whose main category (the first visible one, as on the storefront) customers can see. Drafts, archived products and products only in hidden categories never appear.
- **Variants:** in stock or on backorder. Sold-out variants are left out.
- **Skipped with a warning:** variants without an image or with a zero price, and products without a visible category. The admin lists them per reason with some SKUs.
- **Texts:** the feed's locale (`feeds.locale`, by default the shop's default locale), falling back to the default locale. A variant's title is the product name with its option values ("Taška – zelená") when the product has several variants.
- **Prices:** gross, with VAT, from integer cents. A compare-at price higher than the price is a discount.
- **Images:** the largest JPEG rendition of each image, absolute URLs; the variant's own images first, then those of the whole product.
- **Category:** the path from the top category down to the main category.
- **Colour:** the value of the variant's option whose code is in `feeds.colourOptions` (`colour`, `color`).

## The formats

| Id | Driver | Format |
|---|---|---|
| `google` | `Drivers\GoogleMerchantFeed` | RSS 2.0 with the `g:` namespace: `g:id` (SKU), `g:item_group_id` (product id, only with several variants), title, description, link, `g:image_link` and up to 10 `g:additional_image_link`, `g:price` "12.34 EUR" (the compare-at price when discounted) and `g:sale_price`, availability `in_stock` / `backorder` (with `g:availability_date`), `g:gtin` or `g:identifier_exists` no, `g:brand`, `g:condition` new, `g:product_type` ("A > B"), `g:color`, `g:shipping_weight` ("450 g") |

Formats for national comparison sites come with country packs: the Slovak pack registers Heureka (`feeds/heureka.xml`).

## Serving and caching

- `GET feeds/{id}.xml` serves an enabled feed with `Content-Type: application/xml; charset=UTF-8` and `Last-Modified` (and answers `If-Modified-Since` with 304). It skips CSRF, so a crawler never starts a session.
- An unknown or disabled feed, and a missing or wrong token, are all a plain 404.
- The file is cached in `writable/cache/feeds/<id>.xml`, with the statistics of the run in `<id>.xml.json`. A file older than `feeds.maxAge` is regenerated on the next request.
- `php spark feeds:generate [id]` regenerates every enabled feed, or one. It runs hourly from `app/Config/Tasks.php`.
- A feed is written to a temporary file and renamed into place, so a reader never gets half a file.

## Admin

Marketing › Product feeds (`admin/feeds`, superadmins: `admin.settings`, because the URLs carry the tokens) lists each feed with its URL and a copy button, when it was generated, how many items it has, a Regenerate button (htmx) and the skipped variants. Feeds are switched on and off in config, not there.

## Configuration

`IgniterShop\Feeds\Config\Feeds`, every property overridable in `.env` as `feeds.<property>`, a feed's entry as `feeds.feeds.<id>.<key>`:

| Key | Default | Meaning |
|---|---|---|
| `feeds.feeds.<id>.enabled` | `true` | A disabled feed answers 404 and is not generated |
| `feeds.feeds.<id>.token` | empty | When set, the URL needs `?token=<token>` (compared in constant time) |
| `feeds.maxAge` | `3600` | Seconds a generated file is served before it is regenerated |
| `feeds.cachePath` | `writable/cache/feeds/` | Where the files are kept |
| `feeds.brand` | empty | `g:brand` (and the brand of other formats); empty uses `shop.name` |
| `feeds.currency` | `EUR` | ISO 4217 currency of the prices |
| `feeds.locale` | empty | Locale of the texts; empty is the default locale |
| `feeds.colourOptions` | `colour`, `color` | Option codes whose value is the colour |
| `feeds.backorderDays` | `14` | Days until a backordered variant ships |
| `feeds.batchSize` | `200` | Products read at a time |
| `feeds.skippedExamples` | `20` | SKUs listed per skip reason in the admin |

## Adding a format

Write a class that implements `IgniterShop\Feeds\Contracts\FeedInterface` (or extends `Drivers\XmlFeed`, which brings the content type, price formatting and the removal of characters XML forbids):

- `name()`: shown in the admin;
- `contentType()`: the Content-Type of the file;
- `write(XMLWriter $xml, iterable $items): int`: write the root element and one entry per `FeedItem`, return the count. The generator opens and closes the document; the items come one at a time, so don't collect them.

Register it from your domain's `Config/Registrar.php`:

```php
public static function Feeds(): array
{
    return ['feeds' => ['meta' => ['class' => MetaCatalogFeed::class, 'enabled' => true, 'token' => '']]];
}
```

It is then served at `feeds/meta.xml`, generated by `feeds:generate` and listed in the admin; the admin lists exactly the feeds in the config. The entries are keyed, so Registrars may add them in any order. `.env` is applied after the Registrars, so `feeds.feeds.meta.enabled` and `feeds.feeds.meta.token` work for an added feed as for the platform's.

## Registering the feeds

- **Google Merchant Center:** Products › Data sources › Add product source › "Add products from a file" › "Enter a link to your file": `https://<domain>/feeds/google.xml` (with `?token=…` when set), fetched daily. Country of sale and language as the shop's.
- **Meta Commerce Manager:** Catalogue › Data sources › Data feed › scheduled feed with the same Google URL.
