<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Orders in the admin's global search: by order number (an exact number
 * first), e-mail, or the customer's name or company. Every word of the
 * query has to match one of them.
 */
class OrderSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        $exact = $this->builder()->where('orders.number', $query)->get(1)->getResultArray();
        $ids   = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = $this->builder();

        foreach (SearchTerm::words($query) as $word) {
            $rest->groupStart()
                ->like('orders.number', SearchTerm::like($word), 'after')
                ->orLike('orders.email', SearchTerm::like(mb_strtolower($word)))
                ->orLike('customers.first_name', SearchTerm::like($word))
                ->orLike('customers.last_name', SearchTerm::like($word))
                ->orLike('customers.company_name', SearchTerm::like($word))
                ->groupEnd();
        }

        if ($ids !== []) {
            $rest->whereNotIn('orders.id', $ids);
        }

        $rows = [...$exact, ...$rest->orderBy('orders.id', 'DESC')->get($limit - count($exact))->getResultArray()];

        return array_map($this->result(...), $rows);
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function builder(): BaseBuilder
    {
        return db_connect()->table('orders')
            ->select('orders.id, orders.number, orders.email, orders.status, orders.total_gross, orders.placed_at, customers.first_name, customers.last_name, customers.company_name')
            ->join('customers', 'customers.id = orders.customer_id', 'left');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function result(array $row): AdminSearchResult
    {
        helper('money');

        $name     = trim($row['first_name'] . ' ' . $row['last_name']);
        $subtitle = array_filter([
            $name,
            (string) $row['company_name'],
            (string) $row['email'],
            format_money((int) $row['total_gross']),
            lang('Orders.status.' . $row['status']),
            Time::parse((string) $row['placed_at'])->toLocalizedString(lang('App.formats.date')),
        ], static fn (string $part): bool => $part !== '');

        return new AdminSearchResult(
            group: lang('Orders.admin.nav'),
            title: lang('Orders.admin.order', [(string) $row['number']]),
            url: url_to('admin-order-show', (int) $row['id']),
            subtitle: implode(' · ', $subtitle),
            icon: 'shopping-cart',
        );
    }
}
