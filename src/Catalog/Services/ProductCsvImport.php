<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use Config\Database;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Enums\ProductStatus;
use IgniterShop\Catalog\Enums\StockReason;
use IgniterShop\Catalog\Exceptions\CatalogValidationException;
use IgniterShop\Catalog\Libraries\Money;
use IgniterShop\Core\Services\RunsInTransaction;
use RuntimeException;

/**
 * Reads a product CSV (the export, edited in a spreadsheet) and updates
 * price, stock and status by SKU.
 *
 * The header names the columns, in any order: `sku` and at least one of
 * `price`, `stock` and `status`; other columns are ignored. An empty cell
 * changes nothing. preview() tells what would change, row by row, with
 * the errors of each row; apply() saves the rows without errors in one
 * transaction, prices through ProductService::changePrice() (price
 * history). Status belongs to the product, so it is taken once per
 * product; archived works as the archive action.
 *
 * @phpstan-type ParsedRow array{line: int, sku: string, price: string|null, stock: string|null, status: string|null}
 * @phpstan-type Current   array{variantId: int, productId: int, price: int, stock: int, trackStock: bool, status: string}
 * @phpstan-type Change    array{line: int, sku: string, variantId: int|null, productId: int|null, price: array{int, int}|null, stock: array{int, int}|null, status: array{string, string}|null, errors: list<string>}
 *
 * @internal
 */
final readonly class ProductCsvImport
{
    use RunsInTransaction;

    /**
     * Columns the import reads.
     *
     * @var list<string>
     */
    public const array UPDATABLE = ['price', 'stock', 'status'];

    private const int CHUNK = 500;

    private ProductCsv $config;

    public function __construct(?ProductCsv $config = null)
    {
        $this->config = $config ?? config(ProductCsv::class);
    }

    /**
     * What the file would change.
     *
     * @return list<Change>
     *
     * @throws CatalogValidationException when the file as a whole is refused
     */
    public function preview(string $content): array
    {
        $rows = $this->parse($content);

        return $this->diff($rows, $this->current(array_column($rows, 'sku')));
    }

    /**
     * Saves the changes of the rows without errors.
     *
     * A new stock is set through StockService, recorded as StockReason::Csv.
     *
     * @param int|null $userId the admin applying the file
     *
     * @return array{variants: int, products: int, skipped: int} variants with a new price or stock, products with a new status, rows with errors
     *
     * @throws CatalogValidationException
     */
    public function apply(string $content, ?int $userId = null): array
    {
        $changes = $this->preview($content);
        $service = new ProductService();

        return $this->transaction(Database::connect(), static function () use ($changes, $service, $userId): array {
            $stock  = new StockService();
            $counts = ['variants' => 0, 'products' => 0, 'skipped' => 0];

            foreach ($changes as $change) {
                if ($change['errors'] !== []) {
                    $counts['skipped']++;

                    continue;
                }

                if ($change['variantId'] === null || $change['productId'] === null) {
                    continue;
                }

                if ($change['price'] !== null) {
                    $service->changePrice($change['variantId'], $change['price'][1]);
                }

                if ($change['stock'] !== null) {
                    $stock->set($change['variantId'], $change['stock'][1], StockReason::Csv, null, null, $userId);
                }

                if ($change['price'] !== null || $change['stock'] !== null) {
                    $counts['variants']++;
                }

                if ($change['status'] !== null && $service->setStatus($change['productId'], ProductStatus::from($change['status'][1]))) {
                    $counts['products']++;
                }
            }

            return $counts;
        });
    }

    /**
     * The rows of the file: the header first, then one row per variant.
     * Accepts ";" or "," between columns (whichever the header uses) and an
     * optional UTF-8 byte order mark.
     *
     * @return list<ParsedRow>
     *
     * @throws CatalogValidationException when the file as a whole is refused
     */
    public function parse(string $content): array
    {
        if (strlen($content) > $this->config->maxBytes) {
            throw self::refused('tooLarge', [number_format($this->config->maxBytes / 1024 / 1024, 0)]);
        }

        if (str_starts_with($content, ProductCsvExport::BOM)) {
            $content = substr($content, strlen(ProductCsvExport::BOM));
        }

        // Only SKUs, numbers and status codes are read; drop broken bytes.
        $content = mb_scrub($content, 'UTF-8');

        if (trim($content) === '') {
            throw self::refused('empty');
        }

        $firstLine = strtok($content, "\r\n");
        $delimiter = is_string($firstLine) && substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new RuntimeException('Could not open a temporary stream.');
        }

        fwrite($stream, $content);
        rewind($stream);

        try {
            $columns = $this->header(fgetcsv($stream, null, $delimiter, '"', ''));
            $rows    = [];
            $line    = 1;

            while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $line++;

                if ($cells === [null] || implode('', array_map(strval(...), $cells)) === '') {
                    continue;
                }

                if (count($rows) >= $this->config->maxRows) {
                    throw self::refused('tooManyRows', [$this->config->maxRows]);
                }

                $value  = static fn (string $column): ?string => isset($columns[$column]) ? trim($cells[$columns[$column]] ?? '') : null;
                $rows[] = [
                    'line'   => $line,
                    'sku'    => (string) $value('sku'),
                    'price'  => $value('price'),
                    'stock'  => $value('stock'),
                    'status' => $value('status'),
                ];
            }
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            throw self::refused('empty');
        }

        return $rows;
    }

    /**
     * Compares the rows with the catalog as it is.
     *
     * @param list<ParsedRow>        $rows
     * @param array<string, Current> $current by SKU in lower case
     *
     * @return list<Change>
     */
    public function diff(array $rows, array $current): array
    {
        $changes  = [];
        $seen     = [];
        $statuses = [];

        foreach ($rows as $row) {
            $key    = mb_strtolower($row['sku']);
            $found  = $current[$key] ?? null;
            $change = [
                'line'      => $row['line'],
                'sku'       => $row['sku'],
                'variantId' => $found['variantId'] ?? null,
                'productId' => $found['productId'] ?? null,
                'price'     => null,
                'stock'     => null,
                'status'    => null,
                'errors'    => [],
            ];

            if ($row['sku'] === '') {
                $change['errors'][] = lang('Catalog.admin.csv.errors.skuMissing');
            } elseif (isset($seen[$key])) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.skuTwice', [$seen[$key]]);
            } elseif ($found === null) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.skuUnknown');
            }

            $seen[$key] ??= $row['line'];

            if ($change['errors'] !== [] || $found === null) {
                $changes[] = $change;

                continue;
            }

            $price = self::price($row['price']);

            if ($price === false) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.price');
            } elseif ($price !== null && $price !== $found['price']) {
                $change['price'] = [$found['price'], $price];
            }

            $stock = self::stock($row['stock']);

            if ($stock === false) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.stock');
            } elseif ($stock !== null && ! $found['trackStock']) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.stockNotTracked');
            } elseif ($stock !== null && $stock !== $found['stock']) {
                $change['stock'] = [$found['stock'], $stock];
            }

            $status = self::status($row['status']);

            if ($status === false) {
                $change['errors'][] = lang('Catalog.admin.csv.errors.status', [ProductStatus::list()]);
            } elseif ($status !== null) {
                $before = $statuses[$found['productId']] ?? null;

                if ($before !== null && $before !== $status) {
                    $change['errors'][] = lang('Catalog.admin.csv.errors.statusConflict');
                } elseif ($before === null) {
                    $statuses[$found['productId']] = $status;

                    if ($status !== $found['status']) {
                        $change['status'] = [$found['status'], $status];
                    }
                }
            }

            $changes[] = $change;
        }

        return $changes;
    }

    /**
     * The variants with these SKUs as they are now, deleted variants left
     * out; archived products included (their status may change back).
     *
     * @param list<string> $skus
     *
     * @return array<string, Current> by SKU in lower case
     */
    public function current(array $skus): array
    {
        $skus    = array_values(array_unique(array_filter($skus, static fn (string $sku): bool => $sku !== '')));
        $db      = Database::connect();
        $current = [];

        foreach (array_chunk($skus, self::CHUNK) as $chunk) {
            $rows = $db->table('product_variants v')
                ->select('v.id, v.product_id, v.sku, v.price_gross, v.stock_on_hand, v.track_stock, p.status')
                ->join('products p', 'p.id = v.product_id')
                ->whereIn('v.sku', $chunk)
                ->where('v.deleted_at')
                ->get()
                ->getResultArray();

            foreach ($rows as $row) {
                $current[mb_strtolower((string) $row['sku'])] = [
                    'variantId'  => (int) $row['id'],
                    'productId'  => (int) $row['product_id'],
                    'price'      => (int) $row['price_gross'],
                    'stock'      => (int) $row['stock_on_hand'],
                    'trackStock' => (int) $row['track_stock'] === 1,
                    'status'     => (string) $row['status'],
                ];
            }
        }

        return $current;
    }

    /**
     * Column name => index, from the header row.
     *
     * @param false|list<string|null> $cells
     *
     * @return array<string, int>
     *
     * @throws CatalogValidationException
     */
    private function header(array|false $cells): array
    {
        $columns = [];

        foreach ($cells === false ? [] : $cells as $index => $name) {
            $name = strtolower(trim((string) $name, " \t\"'"));

            if ($name !== '' && ! isset($columns[$name])) {
                $columns[$name] = $index;
            }
        }

        if (! isset($columns['sku']) || array_intersect(self::UPDATABLE, array_keys($columns)) === []) {
            throw self::refused('header', [implode(', ', self::UPDATABLE)]);
        }

        return $columns;
    }

    /**
     * Cents, null for an empty cell (no change), false when invalid. The
     * price must be at least 1 cent; the currency's symbol or code is ignored.
     */
    private static function price(?string $cell): false|int|null
    {
        // A pasted price may carry the currency: its symbol or its code
        helper('money');
        $cell = trim(str_ireplace(array_unique([currency_symbol(), currency_code()]), '', (string) $cell));

        if ($cell === '') {
            return null;
        }

        if (! Money::isValidEuros($cell)) {
            return false;
        }

        $cents = Money::toCents($cell);

        return $cents < 1 ? false : $cents;
    }

    private static function stock(?string $cell): false|int|null
    {
        $cell = str_replace([' ', "\u{00A0}"], '', (string) $cell);

        if ($cell === '') {
            return null;
        }

        return preg_match('/^-?\d{1,9}$/', $cell) === 1 ? (int) $cell : false;
    }

    private static function status(?string $cell): false|string|null
    {
        $cell = strtolower(trim((string) $cell));

        if ($cell === '') {
            return null;
        }

        return ProductStatus::tryFrom($cell)->value ?? false;
    }

    /**
     * @param list<int|string> $params
     */
    private static function refused(string $reason, array $params = []): CatalogValidationException
    {
        return CatalogValidationException::withErrors(['file' => lang('Catalog.admin.csv.errors.' . $reason, $params)]);
    }
}
