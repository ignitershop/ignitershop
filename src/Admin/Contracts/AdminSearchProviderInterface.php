<?php

declare(strict_types=1);

namespace IgniterShop\Admin\Contracts;

use IgniterShop\Admin\Data\AdminSearchResult;

/**
 * One source of the admin's global search (orders, products, customers, …).
 * Registered in `Config\AdminSearch::$providers` from a domain's Registrar.
 * It runs only for users holding its permission.
 */
interface AdminSearchProviderInterface
{
    /**
     * The permission a user needs to see this provider's results, e.g.
     * `orders.manage`. Every user of the admin already has admin.access.
     */
    public function permission(): string;

    /**
     * Records matching the query, exact matches (number, SKU) first.
     *
     * @param string $query trimmed, at least AdminSearch::$minLength characters
     * @param int    $limit the most results to return
     *
     * @return list<AdminSearchResult>
     */
    public function search(string $query, int $limit): array;
}
