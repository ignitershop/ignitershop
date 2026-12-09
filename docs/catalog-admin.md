# Product list tools

The admin product list (`admin/catalog/products`, `IgniterShop\Catalog`) is where a shop owner changes many products quickly. It works with htmx in place and still works without JavaScript. Everything here needs the `catalog.manage` permission. The general admin rules are in [admin-ui.md](admin-ui.md).

## Quick edit

- **What:** click the price, the stock or the status of a row. A small form opens in the cell; Enter saves, Esc or the cross closes it without saving (the row is loaded again from `admin/catalog/products/{id}/row`). A status is saved as soon as it is chosen.
- **Which products:** price and stock only for a product with exactly one variant, and stock only when that variant tracks it. With several variants the cells link to the variants tab of the product. Status works for every product.
- **Saving:** `POST admin/catalog/products/{id}/quick` with `field` (`price`, `stock`, `status`) and `value`. The server validates the value (price as euros, `IgniterShop\Catalog\Libraries\Money`; stock a whole number) and answers with the row and a toast. A refused value keeps the cell open with the error.
- **Rules kept:** a price goes through `ProductService::changePrice()`, so the price history (EU Omnibus) records it. Status goes through `ProductService::setStatus()`: archived also soft-deletes the product (as the archive button does), and any other status brings an archived product back.

## Price and stock on the product page

The Details tab of a product has a "Price and stock" card next to its settings.

- **One variant:** the price and, under Advanced, the original (struck-through) price are saved with `POST admin/catalog/products/{id}/price`, with the same rules as the variant form (`VariantController::priceRules()`) and through `changePrice()`, so the price history records it. Stock is added, removed or set with the inline form of the stock page (`POST admin/catalog/stock/{variant}` with `context=product`), through `StockService`, so each change is a movement. Both answer with the card and a toast; without JavaScript they come back to the product page. A link opens the Variants tab for everything else.
- **More variants:** a summary (price range, total stock of the variants that track it) and a link to the Variants tab.
- The card sits inside the product form and forms cannot nest, so its fields point at two empty forms outside it with the HTML `form` attribute (`_price_card_forms.php`).

## Bulk actions

Check products in the list and the bulk bar appears. Besides putting them into a category or taking them out:

- **Set status:** active, draft or archived, with the same rules as above. The toast reports how many products changed and how many already had that status.
- **Change prices:** raise or lower every variant of the checked products by a percentage (two decimals at most) or a fixed amount in euros. `IgniterShop\Catalog\Libraries\PriceAdjustment` does it with integers only: the result is rounded half up to a cent, never below 1 cent and never above the largest price. A decrease must be below 100 % and an increase at most 1000 %. Every change goes through `changePrice()`; a variant whose price comes out the same is counted as unchanged. Quantity prices and struck-through prices are not changed.

Both ask for confirmation in the admin dialog (`hx-confirm`).

## Duplicate a product

The **Duplicate** button on the product page and the copy icon in the list make a draft copy (`IgniterShop\Catalog\Services\ProductDuplicator`) and open it:

- translations with the name marked as a copy in each locale (`Catalog.admin.productTools.copyName`, "(kópia)" / "(copy)") and new unique slugs;
- variants with new SKUs (`SKU-COPY`, then `SKU-COPY2`, …, shortened to fit 64 characters), their option values and quantity prices;
- categories in the same order, so the main category stays the main one;
- what the [product extensions](#product-extensions) copy (`ProductExtensionInterface::duplicate()`), e.g. a "Can be gift-wrapped" box;
- images processed again from their stored originals through `ProductImageService::copy()`, so the copy has files of its own. An image whose original is missing is left out and logged.

Stock starts at zero and GTINs stay empty on the copy: both belong to the physical goods.

## CSV export and import

**Export** (the link under the list) downloads the list as filtered, every page, one row per variant (`IgniterShop\Catalog\Services\ProductCsvExport`):

| Column | Content |
|---|---|
| `sku` | the variant's SKU |
| `name` | the product name in the default locale |
| `status` | `draft`, `active` or `archived` |
| `price` | the price with VAT, with a decimal comma (`24,90`) |
| `stock` | stock on hand, empty when the variant does not track stock |
| `gtin` | the EAN |
| `categories` | the product's categories in the default locale, the main one first, separated by ` \| ` |

The file is UTF-8 with a byte order mark and `;` between columns, so Excel opens it as it is. A text cell starting with `=`, `+`, `-` or `@` gets a leading apostrophe, so a spreadsheet does not run it as a formula.

**Import** (`admin/catalog/products/import`, `IgniterShop\Catalog\Services\ProductCsvImport`) updates **price, stock and status by SKU**; nothing else is read and nothing is created.

1. **Upload and preview.** The header names the columns, in any order: `sku` and at least one of `price`, `stock`, `status`; `;` or `,` between them. An empty cell changes nothing. The preview lists every row that would change (old → new) and every row with an error: unknown or repeated SKU, an invalid price (at least 0.01), a stock that is not a whole number or a variant that does not track stock, an unknown status, or two rows of one product with different statuses. The file waits under a random name in `uploadPath`, known only to the session that uploaded it.
2. **Apply.** Saves the rows without errors in one transaction: prices through `changePrice()`, statuses through `setStatus()`. Rows with errors are skipped and counted. The file is deleted; a preview not applied is removed after a day.

## Product extensions

Another domain or an add-on can add attributes to every product without the Catalog knowing them: whether it can be personalised with a text, made to measure in a configurator, given a gift wrap. Such an attribute is a **product extension**, a class implementing `IgniterShop\Catalog\Contracts\ProductExtensionInterface`, registered in `IgniterShop\Catalog\Config\Catalog::$productExtensions` from the owner's `Config/Registrar.php`:

```php
public static function Catalog(): array
{
    return ['productExtensions' => [['class' => GiftWrapExtension::class, 'order' => 30]]];
}
```

The extension owns its data (its own table or columns, its own migration); the Catalog only calls it through `service('productExtensions')` (`IgniterShop\Catalog\Libraries\ProductExtensionRegistry`):

| Where | Method | What the extension does |
|---|---|---|
| Admin product form, collapsed "Advanced" block | `rules()`, `formValues()`, `formFields()` | its fields (CI4 rules by field name, the stored values, the HTML); an invalid field opens the block |
| Saving the form | `save()` | stores the posted values of its own fields, in the product's transaction |
| Duplicate | `duplicate()` | copies its data to the copy |
| `catalog:export` / `catalog:import` | `export()`, `import()` | its data under `extensions.<key>` of the product ([Catalog import and export](catalog-import.md)) |
| Storefront | `storefrontValues()` | read-only values for the product page, e.g. `wrappable`; the slot cells read them (`ProductPageContext::value()`, [Page slots](slots.md)). The value `personalizable` (`true`) tells the page that pieces of the product are made to the customer's specification, so they cannot be returned without a reason |

The key (`key()`, 1–30 characters `a-z`, `0-9`, `_`) names the extension in the export and the storefront values; two extensions with the same key are refused. Name form fields so they cannot clash with the product's own (prefixing them with the key is safest). Extensions with equal `order` are sorted by class name.

The platform registers none of its own. An extension that tracks who changed what can write to the product's history with `IgniterShop\Audit\Services\AuditLogger` (`log('product.updated', 'product', $productId, AuditLogger::diff($before, $after))`), as the product's own fields are logged.

## Config

`IgniterShop\Catalog\Config\ProductCsv`, overridable in `.env` with the prefix `productcsv.`:

| Setting | Meaning | Default |
|---|---|---|
| `delimiter` | column separator of the export | `;` |
| `maxBytes` | largest file the import accepts | 2 MB |
| `maxRows` | most data rows in one import | 5000 |
| `uploadPath` | where a file waits between preview and apply | `writable/uploads/product-csv/` |

## Extension points

- `ProductService::setStatus()` and `adjustPrices()` are the service calls behind the bulk actions; they fire the usual `catalog.productChanged` events through the models, so search reindexing follows.
- `ProductCsvImport::parse()` and `diff()` have no database access and can be reused for another source (for example a supplier feed) that produces the same rows.
