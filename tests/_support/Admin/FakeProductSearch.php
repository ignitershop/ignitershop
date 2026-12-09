<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;

/**
 * An admin search provider for the AdminSearchService tests.
 */
final class FakeProductSearch implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'catalog.manage';
    }

    public function search(string $query, int $limit): array
    {
        return [new AdminSearchResult('Products', 'Product ' . $query, '/admin/catalog/products/1', 'SKU-1', 'package')];
    }
}
