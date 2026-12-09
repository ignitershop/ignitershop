<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Products in the admin's global search: by the name in the default
 * locale or the SKU of any of their variants, an exact SKU first. Archived
 * products are found too; deleted ones are not.
 */
class ProductSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'catalog.manage';
    }

    public function search(string $query, int $limit): array
    {
        $exact = $this->builder()
            ->whereIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                ->select('product_id')
                ->from('product_variants')
                ->where('deleted_at')
                ->where('sku', $query))
            ->get($limit)->getResultArray();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = $this->builder()
            ->groupStart()
            ->whereIn('products.id', fn (BaseBuilder $builder): BaseBuilder => $builder
                ->select('product_id')
                ->from('product_translations')
                ->where('locale', $this->locale())
                ->like('name', SearchTerm::like($query)))
            ->orWhereIn('products.id', static fn (BaseBuilder $builder): BaseBuilder => $builder
                ->select('product_id')
                ->from('product_variants')
                ->where('deleted_at')
                ->like('sku', SearchTerm::like($query)))
            ->groupEnd();

        if ($ids !== []) {
            $rest->whereNotIn('products.id', $ids);
        }

        $rows = [...$exact, ...$rest->orderBy('products.id', 'DESC')->get($limit - count($exact))->getResultArray()];

        return array_map($this->result(...), $rows);
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function builder(): BaseBuilder
    {
        $db = db_connect();
        // Correlates the subqueries with the outer row; no input in it
        $productId = $db->protectIdentifiers('products.id');

        return $db->table('products')
            ->select('products.id, products.status')
            ->selectSubquery($db->table('product_translations pt')
                ->select('pt.name')
                ->where('pt.product_id = ' . $productId, null, false)
                ->where('pt.locale', $this->locale())
                ->limit(1), 'name')
            // The SKU of the default variant, else of the first one
            ->selectSubquery($db->table('product_variants pv')
                ->select('pv.sku')
                ->where('pv.product_id = ' . $productId, null, false)
                ->where('pv.deleted_at')
                ->orderBy('pv.is_default', 'DESC')
                ->orderBy('pv.position')
                ->orderBy('pv.id')
                ->limit(1), 'sku')
            ->where('products.deleted_at');
    }

    private function locale(): string
    {
        return config('App')->defaultLocale;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function result(array $row): AdminSearchResult
    {
        $sku = (string) $row['sku'];

        return new AdminSearchResult(
            group: lang('Catalog.admin.products.title'),
            title: $row['name'] === null ? '#' . $row['id'] : (string) $row['name'],
            url: url_to('admin-catalog-product-edit', (int) $row['id']),
            subtitle: implode(' · ', array_filter([$sku, lang('Catalog.status.' . $row['status'])], static fn (string $part): bool => $part !== '')),
            icon: 'package',
        );
    }
}
