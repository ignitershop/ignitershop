<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;

/**
 * An admin search provider for the AdminSearchService tests.
 */
final class FakeOrderSearch implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        $results = [];

        for ($i = 1; $i <= 10; $i++) {
            $results[] = new AdminSearchResult('Orders', 'Order ' . $query . '-' . $i, '/admin/orders/' . $i);
        }

        return $results;
    }
}
