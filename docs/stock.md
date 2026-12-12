# Stock

Stock is kept per product variant (`product_variants.stock_on_hand`) by the `Catalog` domain. Every change is a recorded movement, so the admin can always see why a number changed, who changed it and which order it belongs to.

## Movements

- `IgniterShop\Catalog\Services\StockService` is the only way to change stock. `adjust()` adds or removes pieces, `set()` sets a count and records the difference, and `current()` reads it, optionally with a row lock.
- `ProductVariantModel` ignores `stock_on_hand` on update, so a stray model call cannot bypass the history.
- Each change writes a row to `stock_movements`:
  - the variant and the change, plus the stock after it;
  - the reason, from `Enums\StockReason`;
  - an optional reference (`Libraries\StockReference`: type, id, label, for example the order and its number);
  - a note and the staff user, when there is one.
- A guarded change takes a `floor`. When the result would go below it, `InsufficientStockException` is thrown and nothing is written. Orders use floor 0 unless the variant allows backorders.
- A change of zero records nothing.

| Reason | Written by |
|---|---|
| `order` | placing an order (`OrderPlacementService`), referencing the order |
| `order_cancelled` | cancelling an order (`OrderStatus`), which puts the pieces back once |
| `manual`, `correction` | the admin stock forms; the only reasons staff can pick |
| `quick_edit` | the inline stock field of the product list |
| `import`, `csv` | the catalog importer (new variants only) and the CSV import |
| `return` | reserved for a returns flow; nothing writes it yet |

After every change `catalog.stockChanged` fires with the `StockMovement` and the product id. The Catalog domain uses it to re-index the product in search; an installation can listen for alerts or a warehouse sync.

## Availability: made to order

Each variant has an `availability` (`Enums\Availability`):

- `in_stock` (the default): the stock decides what the customer sees and may buy (`track_stock`, `allow_backorder`, `stock_on_hand`).
- `made_to_order`: made for each order. It can always be bought, its stock is neither checked nor taken, and the storefront, cart, checkout, JSON-LD and feeds say it ships within `lead_time_days` working days (Google gets `backorder` with a date).

The catalog importer reads `availability` and `lead_time_days` per product or variant. The order page uses the lead time too: the line keeps it when the order is placed, and the order's expected dispatch date counts the longest one (see [Order management](order-management.md)).

## Admin

- **Katalóg › Sklad** (`admin/catalog/stock`, `catalog.manage`) lists the variants that track stock, lowest first. It has filters for all, low and out of stock, a search by name or SKU, and an inline add, remove or set form per row (htmx).
- A variant's page has a **Stock movements** card with the latest movements and the same form. The product page shows a short summary of its variants' movements.
- A movement's reference links to the admin page of its source. The routes are configured in `Stock::$referenceRoutes`; an order links to its detail.

## Configuration

`IgniterShop\Catalog\Config\Stock`, overridable in `.env` with the prefix `stock.`:

| Key | Default | Meaning |
|---|---|---|
| `lowStockThreshold` | 2 | the "low stock" filter of the stock page |
| `perPage` | 50 | variants per page of the stock page |
| `historyLimit` | 50 | movements on a variant's page |
| `productSummaryLimit` | 10 | movements in the summary on a product's page |
| `referenceRoutes` | `order => admin-order-show` | where a reference type links to |
| `maxLeadTimeDays` | 365 | the longest lead time a variant may have |

The seller's low-stock e-mail after an order keeps its own threshold, `Orders::$lowStockThreshold`.
