# Extension points

Behaviour that differs between shops sits behind an interface with a default implementation named in a domain's config. An installation, a country pack or an add-on swaps or adds an implementation from its `Config/Registrar.php`, without forking the platform. Every public interface lives in the `Contracts/` folder of its domain (`IgniterShop\<Domain>\Contracts\…Interface`).

This page indexes them all. Other ways to extend the platform have their own pages:

- [Page slots](slots.md): view cells inside a domain's page (the order detail, the customer detail, the product edit, the storefront product page).
- [Extending the layouts](layout-extensions.md): cells in the storefront `<head>` and `<body>`, extra scripts, CSP origins, the admin sidebar.
- [Events](events.md): reacting to what happens (an order placed, an invoice issued).
- [Configuration reference](configuration.md): every config property; the ones marked *class* and *registry* are the extension points below.
- [Country packs](country-packs.md): how a pack registers its implementations.
- [Public API](public-api.md): which classes you may use and extend, and what the version number promises.

## How an implementation is registered

There are three shapes, and the config property tells which one applies:

| Shape | Config property | How to register |
|---|---|---|
| **One implementation** | a class name (`string`), e.g. `Calendar::$driver` | Return the key from your Registrar (`['driver' => MyCalendar::class]`) or set it in `.env` (`calendar.driver`). The last one wins, so only one installation-wide choice exists. |
| **A list of providers** | a list, e.g. `Shop::$sitemapProviders` | Return a list from your Registrar; it is appended to the platform's. Entries may be a class name or `['class' => …, 'order' => 30]`; they are sorted by `order` (lower first, 100 by default). |
| **A map by key** | a map, e.g. `Customers::$businessIdFormats` (country => class) | Return your key; the maps are merged, so the same key replaces the platform's entry. |

Implementations are created without constructor arguments unless the interface says otherwise, and may be created more than once per request.

```php
namespace Acme\Shop\Config;

class Registrar
{
    public static function Shop(): array
    {
        return ['sitemapProviders' => [['class' => \Acme\Shop\BlogSitemap::class, 'order' => 40]]];
    }

    public static function Calendar(): array
    {
        return ['driver' => \Acme\Shop\HolidayCalendar::class];
    }
}
```

## Core

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Core\Contracts\WorkingDayCalendarInterface` | Which days are working days, for deadlines and lead times. Code asks `service('workingDayCalendar')`. See [Working days](working-days.md). | `Core\Config\Calendar::$driver` (one) | `WeekendCalendar` (weekends only, `Calendar::$weekendDays`) | `SlovakCalendar` (Slovak days of rest) |
| `Core\Contracts\ContentSecurityPolicyProviderInterface` | Third-party origins added to the Content-Security-Policy. See [Extending the layouts](layout-extensions.md). | `Core\Config\ContentSecurity::$sourceProviders` (list) | none; Shipping (pickup point pickers) and Consent (measuring tools) add theirs | |
| `Core\Contracts\ShopScriptProviderInterface` | Scripts added after the platform's own on every storefront page. | `Core\Config\ShopLayout::$scriptProviders` (list) | none; Shipping adds the pickup point picker | |
| `Core\Contracts\BusinessIdExamplesInterface` | Placeholders of the business ids on the seller form, so Settings need not depend on Customers. | `Settings\Config\SellerForm::$businessIdExamples` (one) | null (generic placeholders); Customers registers `SellerBusinessIdExamples` | |

## Admin

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Admin\Contracts\AdminSearchProviderInterface` | One group of results in the admin's global search (Ctrl+K). See [Admin UI](admin-ui.md). | `Admin\Config\AdminSearch::$providers` (list) | none; Catalog, Orders, Customers, Inquiries, Returns, Invoices and Discounts add theirs | |
| `Admin\Contracts\DashboardNoticeProviderInterface` | Notices at the top of the dashboard (missing translations, zero tax rates, …). | `Admin\Config\Dashboard::$noticeProviders` (list) | none; Tax, Languages and Cart add theirs | |
| `Admin\Contracts\DashboardStatsProviderInterface` | The dashboard figures: KPIs, revenue chart, top products, latest orders, low stock. | `Admin\Config\Dashboard::$statsProvider` (one) | null (notices and a welcome card); Orders registers `DashboardStats` | |

## Catalog

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Catalog\Contracts\RichTextInterface` | Turns stored descriptions into safe HTML and plain text; `service('richText')`. See [Formatted descriptions](rich-text.md). | `Catalog\Config\RichText::$renderer` (one) | `MarkdownText` | |
| `Catalog\Contracts\MetaSuggesterInterface` | Suggests the meta title and description when the admin leaves them empty. | `Catalog\Config\Seo::$suggester` (one) | `DefaultMetaSuggester` | |
| `Catalog\Contracts\ProductExtensionInterface` | Attributes another domain or an add-on adds to every product: admin form fields (in the "Advanced" block), their saving, copy, export and import (`extensions.<key>`), and read-only storefront values for the product page slots. Code asks `service('productExtensions')`. See [Product extensions](catalog-admin.md#product-extensions). | `Catalog\Config\Catalog::$productExtensions` (list) | none | |
| `Catalog\Contracts\CatalogSectionInterface` | An extra part of `catalog:export` / `catalog:import` (settings, content pages). See [Catalog import and export](catalog-import.md). | `Catalog\Config\Catalog::$sections` (list) | `SettingsSection`; Pages adds `PagesSection` | |

## Cart and discounts

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Cart\Contracts\DiscountProviderInterface` | The discount step of the cart calculation. | `Cart\Config\Cart::$discountProvider` (one) | `NoDiscount`; Discounts registers `DiscountProvider` | |
| `Cart\Contracts\InquiryLineProviderInterface` | Prices cart lines that are accepted quotes. | `Cart\Config\Cart::$inquiryLineProvider` (one) | null (such lines are unavailable); Inquiries registers `InquiryCartLines` | |
| `Discounts\Contracts\StackingPolicyInterface` | Which of the discounts a cart qualifies for apply together. See [Discounts](discounts.md). | `Discounts\Config\Discounts::$stackingPolicy` (one) | `BestSingleDiscount` | |

## Customers

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Customers\Contracts\BusinessIdFormatInterface` | Form check, pattern and example of the company, tax and VAT id of one country. See [Customers and business identifiers](customers.md). | `Customers\Config\Customers::$businessIdFormats` (map: country => class) | `GenericBusinessIdFormat` for every country not listed | `SlovakBusinessIdFormat` (`SK`: IČO, DIČ, IČ DPH) |
| `Customers\Contracts\CustomerListColumnsInterface` | Columns another domain adds to the admin customer list. | `Customers\Config\Customers::$listColumns` (list) | none; Orders adds order count and revenue | |

Postal code formats are a plain map without an interface: `Customers::$postalCodePatterns` (country => regular expression); the Slovak pack adds `SK`.

## Inquiries

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Inquiries\Contracts\InquiryTypeInterface` | One kind of customer request: its form fields and rules, the products it accepts, what it stores in `inquiries.details` and how it shows them. Code asks `service('inquiryTypes')`. See [Inquiries and quotes](inquiries.md). | `Inquiries\Config\Inquiries::$types` (list) | none, packages register theirs; a stored request of a type no longer registered gets `UnknownInquiryType` | |

## Invoices

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Invoices\Contracts\EInvoiceRequirementInterface` | Whether a document must also be a structured e-invoice (national law). See [E-invoices](e-invoices.md). | `Invoices\Config\Invoices::$einvoiceRequirement` (one) | `NoEInvoiceRequirement` | `SlovakEInvoiceRequirement` (domestic B2B from `einvoicing.requiredFrom`) |
| `Invoices\Contracts\EInvoiceTransportInterface` | Hands an e-invoice to a Peppol access point. | `Invoices\Config\Invoices::$einvoiceTransport` (one) | `NullEInvoiceTransport` (sends nothing, leaves it pending) | |
| `Invoices\Contracts\EInvoiceExporterInterface` | Turns a document snapshot into e-invoice XML (the stored file must be `.xml`). | `Invoices\Config\Invoices::$einvoiceExporter` (one) | `UblInvoiceExporter` (UBL, Peppol BIS Billing 3.0) | |
| `Invoices\Contracts\InvoiceDetailCardInterface` | An extra card on the admin invoice detail, for a package that does something with issued documents. See [Invoices](invoices.md). | `Invoices\Config\Invoices::$detailCards` (list) | none | `InvoiceKros` (KROS sync status) |

## Payments

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Payments\Contracts\PaymentDriverInterface` | Starts a payment for an order; the driver of a payment method. See [Payments](payments.md). | `Payments\Config\Payments::$drivers` (code => class; the method stores the code; see [Payments](payments.md)) | `BankTransfer`, `CashOnDelivery` | |
| `Payments\Contracts\OnlinePaymentDriverInterface` | A payment driver backed by an online gateway (extends `PaymentDriverInterface`): create the payment, verify notifications, fetch the status, refund. See [Payments](payments.md#online-payments-of-an-order). | as above | none; the Comgate add-on ships `Comgate` | |
| `Payments\Contracts\PaymentReferenceInterface` | The payment reference of an order (what the customer quotes with a bank transfer). | `Payments\Config\Payments::$reference` (one) | `OrderNumberReference` (the order number) | `VariableSymbol` (up to ten digits) |
| `Payments\Contracts\PaymentQrProviderInterface` | One payment QR standard for bank transfers; the first that supports a payment draws it. | `Payments\Config\Payments::$qrProviders` (list) | none (no QR code) | `PayBySquare` |

## Shipping

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Shipping\Contracts\ShippingDriverInterface` | Prices a shipping method for a cart; the driver of a shipping method. See [Shipping carriers](shipping-carriers.md). | `Shipping\Config\Shipping::$drivers` (code => class; the method stores the code; see [Shipping carriers](shipping-carriers.md)) | `Pickup` (personal pickup) | |
| `Shipping\Contracts\CarrierDriverInterface` | A shipping driver whose parcels a carrier moves (names the carrier by code); extends `ShippingDriverInterface`. | as above | `FlatRate` | |
| `Shipping\Contracts\PickupPointDriverInterface` | A shipping driver whose parcels go to a pickup point the customer picks; extends `CarrierDriverInterface`. | as above | none; the Packeta add-on ships `PacketaPickup` | |
| `Shipping\Contracts\CarrierInterface` | A carrier (a company or a manual process), by code. | `Shipping\Config\Shipping::$carriers` (map: code => class) | `manual` => `ManualCarrier` | |
| `Shipping\Contracts\ShipmentProviderInterface` | A carrier that creates shipments, prints labels and reports their status (extends `CarrierInterface`). | implemented by a carrier | `ManualCarrier`; the Packeta add-on ships `PacketaCarrier` | |
| `Shipping\Contracts\PickupPointProviderInterface` | A carrier whose customers pick a pickup point at checkout: the picker, its scripts and CSP origins, the validation (extends `CarrierInterface`). | implemented by a carrier | none; the Packeta add-on ships `PacketaCarrier` | |

## Storefront

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Shop\Contracts\SitemapProviderInterface` | URLs in `sitemap.xml`. | `Shop\Config\Shop::$sitemapProviders` (list) | `CatalogSitemapProvider`; Pages and Inquiries add theirs | |
| `Shop\Contracts\ProductRatingProviderInterface` | Product ratings on cards, the product page and in JSON-LD; the first provider wins. | `Shop\Config\Shop::$ratingProviders` (list) | none (no ratings); Reviews registers `RatingProvider` | |
| `Shop\Contracts\ProductSummaryProviderInterface` | Name, link, photo and price of products shown outside the Shop domain (cart lines, wishlist page). | `Cart\Config\Cart::$productSummaryProvider` and `Wishlist\Config\Wishlist::$productSummaryProvider` (one each) | null; Shop registers `StorefrontProductSummaries` | |
| `Shop\Contracts\InstagramFeedInterface` | Posts of the home page's Instagram section. See [Home page](home-page.md). | `Shop\Config\Home::$instagramFeed` (one) | `ManualInstagramFeed` (posts entered in Settings › Home page) | |
| `Feeds\Contracts\FeedInterface` | A product feed format, served at `feeds/<id>.xml`. See [Product feeds](feeds.md). | `Feeds\Config\Feeds::$feeds` (map: id => class, enabled, token) | `GoogleMerchantFeed` (extends `XmlFeed`) | `HeurekaFeed` (`heureka`) |

## Search, languages, mail, media

| Interface | What it is for | Registered in | Default | Slovak pack |
|---|---|---|---|---|
| `Search\Contracts\SearchEngineInterface` | The search engine; `service('search')`. Takes a `SearchQuery`, answers a `SearchResponse` or null (then the database answers). See [Search](search.md). | `Search\Config\Search::$engine` (one) | `DatabaseEngine` (no index; the add-on `ignitershop/meilisearch` registers `MeilisearchEngine`, see [Meilisearch](meilisearch.md)) | |
| `Search\Contracts\IndexerInterface` | How one entity type is mirrored into the search index. | `Search\Config\Search::$indexers` (list) | none; Catalog adds `ProductIndexer` | |
| `Languages\Contracts\TranslationCoverageInterface` | Counts records without a translation in a language, for the admin warning. See [Languages](languages.md). | `Languages\Config\Languages::$coverageProviders` (list) | none; Catalog, Pages, Discounts, Payments and Shipping add subclasses of `TableTranslationCoverage` for their tables | |
| `Mail\Contracts\EmailLinkProviderInterface` | Links in the footer of customer e-mails (when `emailFooterLinks` is on). | `Mail\Config\Mail::$linkProviders` (list) | Pages: the terms, returns and contact pages | |
| `Mail\Contracts\MailProviderInterface` | A way to send the shop's e-mail, chosen in Settings › E-mail. See [Mail](mail.md). | `Mail\Config\Mail::$providers` (map: id => class) | `env`, `smtp`, `google_workspace` | |
| `Media\Contracts\FileStoreInterface` | Where stored files live (local disk, object storage). See [Media](media.md). | `Media\Config\Media::$store` (one) | `LocalFileStore` | |
| `Media\Contracts\MediaSourceInterface` | The owner of a kind of file, deciding who may see and manage it. | `Media\Config\Media::$sources` (map: source => class) | none; Catalog adds `product` (`ProductDocuments`) | |

## Registries without an interface

Some extension points are plain lists or maps in config:

| Config property | What you add |
|---|---|
| `Admin\Config\AdminMenu::$items`, `$sections` | Admin sidebar entries and sections ([Admin UI](admin-ui.md)) |
| `Admin\Config\AdminSearch::$actions` | Quick actions in the command palette |
| `Account\Config\Account::$navigation` | Entries of the customer account navigation |
| `Core\Config\Slots::$cells` | View cells in page slots ([Page slots](slots.md)) |
| `Core\Config\ShopLayout::$headCells`, `$bodyCells` | View cells on every storefront page ([Extending the layouts](layout-extensions.md)) |
| `Core\Config\CsrfExempt::$paths` | Webhook paths that verify a signature instead of a CSRF token |
| `Core\Config\PrivatePaths::$paths`, `$disallow` | Paths of private pages (`noindex` header) and the ones robots.txt forbids (`$disallow`) |
| `Core\Config\Install::$seeders` | Seeders `app:init` runs ([Base data of a new shop](install-data.md)) |
| `Core\Config\Texts::$overrides` | Namespaces whose language files replace single platform texts ([Country packs](country-packs.md)) |
| `Customers\Config\Customers::$postalCodePatterns` | Postal code format of a country |
| `Catalog\Config\Stock::$referenceRoutes` | Admin route a stock movement's reference links to |
| `Catalog\Config\Catalog::$settings` | Settings `catalog:export` carries |
