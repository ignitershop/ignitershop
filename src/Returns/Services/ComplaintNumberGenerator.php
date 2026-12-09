<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Returns\Config\Returns;
use LogicException;
use OverflowException;

/**
 * Complaint numbers: a prefix (Returns::$complaintNumberPrefix), the year
 * and six digits, counted per year (C2026000001, C2026000002, …). The
 * counter is the `complaints` row of
 * the Orders `sequences` table, locked with SELECT … FOR UPDATE inside the
 * caller's transaction, the same as order and invoice numbers.
 *
 * @internal
 */
final readonly class ComplaintNumberGenerator
{
    public const string SEQUENCE  = 'complaints';
    public const int MAX_PER_YEAR = 999_999;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @throws LogicException    outside a transaction
     * @throws OverflowException when a year runs out of numbers
     */
    public function next(?DateTimeInterface $at = null): string
    {
        if ($this->db->transDepth === 0) {
            throw new LogicException('Complaint numbers are allocated inside a transaction.');
        }

        $year = (int) ($at ?? Time::now())->format('Y');
        $now  = Time::now()->toDateTimeString();

        $this->db->table('sequences')->ignore()->insert([
            'name'       => self::SEQUENCE,
            'year'       => $year,
            'last_value' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // last_value is quoted: MySQL 8 reserves it (a window function)
        $result = $this->db->query(
            'SELECT id, ' . $this->db->escapeIdentifiers('last_value') . ' FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable('sequences'))
            . ' WHERE name = ? AND year = ? FOR UPDATE',
            [self::SEQUENCE, $year],
        );
        $row = $result instanceof BaseResult ? $result->getRowArray() : null;

        if ($row === null) {
            throw new LogicException(sprintf('Sequence %s/%d is missing.', self::SEQUENCE, $year));
        }

        $value = (int) $row['last_value'] + 1;

        if ($value > self::MAX_PER_YEAR) {
            throw new OverflowException(sprintf('Complaint numbers for %d are used up.', $year));
        }

        $this->db->table('sequences')
            ->where('id', (int) $row['id'])
            ->update(['last_value' => $value, 'updated_at' => $now]);

        return self::format(config(Returns::class)->complaintNumberPrefix, $year, $value);
    }

    public static function format(string $prefix, int $year, int $value): string
    {
        return sprintf('%s%04d%06d', $prefix, $year, $value);
    }
}
