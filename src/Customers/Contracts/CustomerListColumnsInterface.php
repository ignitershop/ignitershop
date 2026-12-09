<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Contracts;

use IgniterShop\Customers\Entities\Customer;

/**
 * Columns another domain adds to the admin customer list (the order count
 * and revenue of Orders, …). Registered in `Config\Customers::$listColumns`
 * from the domain's Registrar:
 *
 *     public static function Customers(): array
 *     {
 *         return ['listColumns' => [['class' => MyColumns::class, 'order' => 10]]];
 *     }
 *
 * The columns are shown between the marketing consent and the created
 * date, lowest `order` first. Labels and values are plain text; the list
 * escapes them.
 */
interface CustomerListColumnsInterface
{
    /**
     * The column headers.
     *
     * @return list<array{label: string, class?: string}> `class` is put on the th and td (e.g. text-end)
     */
    public function headers(): array;

    /**
     * The values of the customers on one page of the list, one per header
     * and in the same order. Called once per page, so a provider loads
     * what it needs for every customer in one query.
     *
     * @param list<Customer> $customers
     *
     * @return array<int, list<string>> customer id => values
     */
    public function values(array $customers): array;
}
