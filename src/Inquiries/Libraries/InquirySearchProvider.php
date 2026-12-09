<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Customer requests in the admin's global search: by request
 * number (an exact number first), e-mail, name or product.
 */
class InquirySearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        $exact = $this->builder()->where('number', $query)->get(1)->getResultArray();
        $ids   = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return array_map($this->result(...), $exact);
        }

        $rest = $this->builder()
            ->groupStart()
            ->like('number', SearchTerm::like($query), 'after')
            ->orLike('email', SearchTerm::like(mb_strtolower($query)))
            ->orLike('name', SearchTerm::like($query))
            ->orLike('product_name', SearchTerm::like($query))
            ->groupEnd();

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
        return db_connect()->table('inquiries')->select('id, number, status, name, email, product_name');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function result(array $row): AdminSearchResult
    {
        $subtitle = array_filter([
            (string) $row['name'],
            (string) $row['email'],
            (string) $row['product_name'],
            lang('Inquiries.status.' . $row['status']),
        ], static fn (string $part): bool => $part !== '');

        return new AdminSearchResult(
            group: lang('Inquiries.admin.nav'),
            title: lang('Inquiries.admin.inquiry', [(string) $row['number']]),
            url: url_to('admin-inquiry-show', (int) $row['id']),
            subtitle: implode(' · ', $subtitle),
            icon: 'ruler-measure',
        );
    }
}
