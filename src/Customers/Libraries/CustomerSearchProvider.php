<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Customers in the admin's global search: by name, e-mail, company or
 * company ID, an exact e-mail or company ID first. Every word of the query
 * has to match one of them, so "jana novak" finds Jana Nováková.
 */
class CustomerSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'customers.manage';
    }

    public function search(string $query, int $limit): array
    {
        $exact = $this->builder()
            ->groupStart()
            ->where('email', mb_strtolower($query))
            ->orWhere('company_id', $query)
            ->groupEnd()
            ->orderBy('id', 'DESC')
            ->get($limit)->getResultArray();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = $this->builder();

        foreach (SearchTerm::words($query) as $word) {
            $rest->groupStart()
                ->like('first_name', SearchTerm::like($word))
                ->orLike('last_name', SearchTerm::like($word))
                ->orLike('email', SearchTerm::like(mb_strtolower($word)))
                ->orLike('company_name', SearchTerm::like($word))
                ->orLike('company_id', SearchTerm::like($word), 'after')
                ->groupEnd();
        }

        if ($ids !== []) {
            $rest->whereNotIn('id', $ids);
        }

        $rows = [...$exact, ...$rest->orderBy('id', 'DESC')->get($limit - count($exact))->getResultArray()];

        return array_map($this->result(...), $rows);
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function builder(): BaseBuilder
    {
        return db_connect()->table('customers')
            ->select('id, email, first_name, last_name, company_name, company_id')
            ->where('deleted_at');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function result(array $row): AdminSearchResult
    {
        $name    = trim($row['first_name'] . ' ' . $row['last_name']);
        $company = trim($row['company_name'] . ((string) $row['company_id'] === '' ? '' : ' (' . $row['company_id'] . ')'));

        return new AdminSearchResult(
            group: lang('Customers.admin.nav'),
            title: $name === '' ? (string) $row['email'] : $name,
            url: url_to('admin-customer-show', (int) $row['id']),
            subtitle: implode(' · ', array_filter([$name === '' ? '' : (string) $row['email'], $company], static fn (string $part): bool => $part !== '')),
            icon: (string) $row['company_name'] === '' ? 'user' : 'building',
        );
    }
}
