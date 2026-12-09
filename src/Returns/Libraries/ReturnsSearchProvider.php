<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use IgniterShop\Admin\Contracts\AdminSearchProviderInterface;
use IgniterShop\Admin\Data\AdminSearchResult;
use IgniterShop\Admin\Libraries\SearchTerm;

/**
 * Complaints and withdrawals in the admin's global search, as two groups.
 * A complaint is found by its number (an exact number first), a withdrawal
 * by the number of its order (an exact number first); both by the
 * customer's name or e-mail.
 */
class ReturnsSearchProvider implements AdminSearchProviderInterface
{
    public function permission(): string
    {
        return 'orders.manage';
    }

    public function search(string $query, int $limit): array
    {
        return [
            ...array_map($this->complaint(...), $this->rows($this->complaints(...), 'complaints', 'complaints.number', $query, $limit)),
            ...array_map($this->withdrawal(...), $this->rows($this->withdrawals(...), 'withdrawals', 'orders.number', $query, $limit)),
        ];
    }

    /**
     * Rows whose number equals the query first, then those matching it.
     *
     * @param callable(): BaseBuilder<BaseConnection<object|resource, object|resource>> $builder
     *
     * @return list<array<string, mixed>>
     */
    private function rows(callable $builder, string $table, string $number, string $query, int $limit): array
    {
        $exact = $builder()->where($number, $query)->orderBy($table . '.id', 'DESC')->get($limit)->getResultArray();
        $ids   = array_map(static fn (array $row): int => (int) $row['id'], $exact);

        if (count($exact) >= $limit) {
            return $exact;
        }

        $rest = $builder()
            ->groupStart()
            ->like($number, SearchTerm::like($query), 'after')
            ->orLike($table . '.email', SearchTerm::like(mb_strtolower($query)))
            ->orLike($table . '.name', SearchTerm::like($query))
            ->groupEnd();

        if ($ids !== []) {
            $rest->whereNotIn($table . '.id', $ids);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = [...$exact, ...$rest->orderBy($table . '.id', 'DESC')->get($limit - count($exact))->getResultArray()];

        return $rows;
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function complaints(): BaseBuilder
    {
        return db_connect()->table('complaints')
            ->select('complaints.id, complaints.number, complaints.status, complaints.name, complaints.email, complaints.item_name');
    }

    /**
     * @return BaseBuilder<BaseConnection<object|resource, object|resource>>
     */
    private function withdrawals(): BaseBuilder
    {
        return db_connect()->table('withdrawals')
            ->select('withdrawals.id, withdrawals.status, withdrawals.name, withdrawals.email, orders.number')
            ->join('orders', 'orders.id = withdrawals.order_id');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function complaint(array $row): AdminSearchResult
    {
        return new AdminSearchResult(
            group: lang('Returns.admin.complaints'),
            title: lang('Returns.admin.complaint', [(string) $row['number']]),
            url: url_to('admin-complaint-show', (int) $row['id']),
            subtitle: $this->subtitle([(string) $row['name'], (string) $row['email'], (string) $row['item_name'], lang('Returns.complaintStatus.' . $row['status'])]),
            icon: 'message-report',
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function withdrawal(array $row): AdminSearchResult
    {
        return new AdminSearchResult(
            group: lang('Returns.admin.withdrawals'),
            title: lang('Returns.admin.withdrawal', [(string) $row['number']]),
            url: url_to('admin-withdrawal-show', (int) $row['id']),
            subtitle: $this->subtitle([(string) $row['name'], (string) $row['email'], lang('Returns.withdrawalStatus.' . $row['status'])]),
            icon: 'arrow-back-up',
        );
    }

    /**
     * @param list<string> $parts
     */
    private function subtitle(array $parts): string
    {
        return implode(' · ', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
