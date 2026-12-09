<?php

declare(strict_types=1);

namespace IgniterShop\Shop\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use IgniterShop\Catalog\Entities\ProductVariant;
use IgniterShop\Catalog\Models\ProductVariantModel;

/**
 * Live variants of products and their option values ("Size": M), with
 * option and value names in the requested locale.
 *
 * @internal
 */
final readonly class StorefrontVariants
{
    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(private CatalogTexts $texts, ?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Live variants per product, in their display order.
     *
     * @param list<int> $productIds
     *
     * @return array<int, non-empty-list<ProductVariant>>
     */
    public function ofProducts(array $productIds): array
    {
        /** @var list<ProductVariant> $variants */
        $variants = model(ProductVariantModel::class, false)
            ->whereIn('product_id', $productIds)
            ->orderBy('position', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $byProduct = [];

        foreach ($variants as $variant) {
            $byProduct[$variant->product_id][] = $variant;
        }

        return $byProduct;
    }

    /**
     * The option values of each variant, options in their position order.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, list<array{option: string, value: string, swatch: string|null}>>
     */
    public function optionsOf(array $variantIds, string $locale): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = $this->db->table('variant_option_values vov')
            ->select('vov.variant_id, ov.id AS value_id, ov.option_id, ov.swatch')
            ->join('option_values ov', 'ov.id = vov.option_value_id')
            ->join('options o', 'o.id = ov.option_id')
            ->whereIn('vov.variant_id', $variantIds)
            ->orderBy('o.position', 'ASC')
            ->orderBy('o.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $options = $this->texts->translations('option_translations', 'option_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['option_id'], $rows))), $locale);
        $values  = $this->texts->translations('option_value_translations', 'option_value_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['value_id'], $rows))), $locale);
        $result  = [];

        foreach ($rows as $row) {
            $result[(int) $row['variant_id']][] = [
                'option' => (string) ($options[(int) $row['option_id']]['name'] ?? ''),
                'value'  => (string) ($values[(int) $row['value_id']]['name'] ?? ''),
                'swatch' => $row['swatch'] === null || $row['swatch'] === '' ? null : (string) $row['swatch'],
            ];
        }

        return $result;
    }

    /**
     * Option values grouped by their option ("Size": S, M, L), options and
     * values in their position order, names in the locale.
     *
     * @param list<int> $valueIds
     *
     * @return list<array{optionId: int, option: string, values: array<int, string>}>
     */
    public function optionValueGroups(array $valueIds, string $locale): array
    {
        if ($valueIds === []) {
            return [];
        }

        $rows = $this->db->table('option_values ov')
            ->select('ov.id, ov.option_id')
            ->join('options o', 'o.id = ov.option_id')
            ->whereIn('ov.id', $valueIds)
            ->orderBy('o.position', 'ASC')
            ->orderBy('o.id', 'ASC')
            ->orderBy('ov.position', 'ASC')
            ->orderBy('ov.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $options = $this->texts->translations('option_translations', 'option_id', array_values(array_unique(array_map(static fn (array $row): int => (int) $row['option_id'], $rows))), $locale);
        $values  = $this->texts->translations('option_value_translations', 'option_value_id', array_map(static fn (array $row): int => (int) $row['id'], $rows), $locale);
        $groups  = [];

        foreach ($rows as $row) {
            $optionId = (int) $row['option_id'];
            $valueId  = (int) $row['id'];

            $groups[$optionId] ??= ['optionId' => $optionId, 'option' => (string) ($options[$optionId]['name'] ?? ''), 'values' => []];
            $groups[$optionId]['values'][$valueId] = (string) ($values[$valueId]['name'] ?? '');
        }

        return array_values($groups);
    }
}
