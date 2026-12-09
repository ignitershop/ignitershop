<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Invoices and credit notes in the admin's global search: by document
 * number (an exact number first), order number, or the customer's name
 * or company. Every word of the query has to match one of them.
 */
class InvoiceSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        $exact = $this->builder()->where('invoices.number', $query)->get(1)->getResultArray();
        $ids   = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = $this->builder();

        foreach (SearchTerm::words($query) as $word) {
            $rest->groupStart()
                ->like('invoices.number', SearchTerm::like($word), 'after')
                ->orLike('orders.number', SearchTerm::like($word), 'after')
                ->orLike('customers.first_name', SearchTerm::like($word))
                ->orLike('customers.last_name', SearchTerm::like($word))
                ->orLike('customers.company_name', SearchTerm::like($word))
                ->groupEnd();
        }

        if ($ids !== []) {
            $rest->whereNotIn('invoices.id', $ids);
        }

        $rows = [...$exact, ...$rest->orderBy('invoices.id', 'DESC')->get($limit - count($exact))->getResultArray()];

        return array_map($this->result(...), $rows);
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function builder(): BaseBuilder
    {
        return db_connect()->table('invoices')
            ->select('invoices.id, invoices.number, invoices.type, invoices.total_gross, invoices.issued_at, customers.first_name, customers.last_name, customers.company_name')
            ->join('orders', 'orders.id = invoices.order_id')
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
            format_money((int) $row['total_gross']),
            Time::parse((string) $row['issued_at'])->toLocalizedString(lang('App.formats.date')),
        ], static fn (string $part): bool => $part !== '');

        return new AdminSearchResult(
            group: lang('Invoices.admin.title'),
            title: lang('Invoices.type.' . $row['type']) . ' ' . $row['number'],
            url: url_to('admin-invoice-show', (int) $row['id']),
            subtitle: implode(' · ', $subtitle),
            icon: 'file-invoice',
        );
    }
}
