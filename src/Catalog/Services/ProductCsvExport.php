<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Config\ProductCsv;
use IgniterShop\Catalog\Libraries\Money;
use RuntimeException;

/**
 * The product list as a CSV file for a spreadsheet: one row per variant
 * with its SKU, the product name in the default locale, status, price with
 * VAT, stock, GTIN and categories. UTF-8 with a byte order mark and ";"
 * between columns, so Excel opens it as it is. ProductCsvImport reads the
 * same file back.
 *
 * @internal
 */
final readonly class ProductCsvExport
{
    /**
     * @var list<string>
     */
    public const array COLUMNS = ['sku', 'name', 'status', 'price', 'stock', 'gtin', 'categories'];

    public const string BOM = "\u{FEFF}";
    private const int CHUNK = 500;

    private ProductCsv $config;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    public function __construct(?ProductCsv $config = null)
    {
        $this->config = $config ?? config(ProductCsv::class);
        $this->db     = Database::connect();
    }

    /**
     * The file for the products, in the given order.
     *
     * @param list<int> $productIds
     */
    public function csv(array $productIds): string
    {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new RuntimeException('Could not open a temporary stream.');
        }

        fwrite($stream, self::BOM);
        fputcsv($stream, self::COLUMNS, $this->config->delimiter, '"', '');

        foreach ($this->rows($productIds) as $row) {
            fputcsv($stream, $row, $this->config->delimiter, '"', '');
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * One row per variant (deleted variants left out), the products in the
     * given order and each product's default variant first.
     *
     * @param list<int> $productIds
     *
     * @return list<list<string>>
     */
    public function rows(array $productIds): array
    {
        $rows   = [];
        $locale = config('App')->defaultLocale;

        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            $names      = $this->names($chunk, $locale);
            $categories = $this->categories($chunk, $locale);
            $byProduct  = [];

            $variants = $this->db->table('product_variants v')
                ->select('v.product_id, v.sku, v.gtin, v.price_gross, v.stock_on_hand, v.track_stock, p.status')
                ->join('products p', 'p.id = v.product_id')
                ->whereIn('v.product_id', $chunk)
                ->where('v.deleted_at')
                ->orderBy('v.is_default', 'DESC')
                ->orderBy('v.position', 'ASC')
                ->orderBy('v.id', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($variants as $variant) {
                $byProduct[(int) $variant['product_id']][] = $variant;
            }

            foreach ($chunk as $productId) {
                foreach ($byProduct[$productId] ?? [] as $variant) {
                    $rows[] = [
                        (string) $variant['sku'],
                        self::cell($names[$productId] ?? ''),
                        (string) $variant['status'],
                        Money::toEuros((int) $variant['price_gross']),
                        (int) $variant['track_stock'] === 1 ? (string) $variant['stock_on_hand'] : '',
                        (string) ($variant['gtin'] ?? ''),
                        self::cell(implode(' | ', $categories[$productId] ?? [])),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * A text cell a spreadsheet will not run as a formula: one starting
     * with =, +, -, @ or a control character gets a leading apostrophe.
     */
    public static function cell(string $text): string
    {
        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true) ? "'" . $text : $text;
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, string>
     */
    private function names(array $productIds, string $locale): array
    {
        $rows = $this->db->table('product_translations')
            ->select('product_id, name')
            ->whereIn('product_id', $productIds)
            ->where('locale', $locale)
            ->get()
            ->getResultArray();

        return array_column($rows, 'name', 'product_id');
    }

    /**
     * Category names of each product, the main one first.
     *
     * @param list<int> $productIds
     *
     * @return array<int, list<string>>
     */
    private function categories(array $productIds, string $locale): array
    {
        $rows = $this->db->table('product_categories pc')
            ->select('pc.product_id, ct.name')
            ->join('category_translations ct', 'ct.category_id = pc.category_id')
            ->whereIn('pc.product_id', $productIds)
            ->where('ct.locale', $locale)
            ->orderBy('pc.position', 'ASC')
            ->get()
            ->getResultArray();

        $categories = [];

        foreach ($rows as $row) {
            $categories[(int) $row['product_id']][] = (string) $row['name'];
        }

        return $categories;
    }
}
