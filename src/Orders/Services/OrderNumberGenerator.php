<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\I18n\Time;
use DateTimeInterface;
use LogicException;
use OverflowException;

/**
 * Order numbers: the year followed by six digits, counted per year
 * (2026000001, 2026000002, …; 2027000001 next January).
 *
 * The counter is a row in `sequences`, locked with SELECT … FOR UPDATE, so
 * concurrent placements wait for each other and never share a number. The
 * caller's transaction holds the lock until it commits; a rolled back order
 * gives its number back, so the series has no gaps.
 *
 * @internal
 */
final readonly class OrderNumberGenerator
{
    public const string SEQUENCE = 'orders';

    /**
     * Highest counter value per year: six digits.
     */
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
     * The next order number. Must run inside a transaction.
     *
     * @throws LogicException    outside a transaction (the lock would be released at once)
     * @throws OverflowException when a year runs out of numbers
     */
    public function next(?DateTimeInterface $at = null): string
    {
        if ($this->db->transDepth === 0) {
            throw new LogicException('Order numbers are allocated inside a transaction.');
        }

        $year  = (int) ($at ?? Time::now())->format('Y');
        $value = $this->increment(self::SEQUENCE, $year);

        if ($value > self::MAX_PER_YEAR) {
            throw new OverflowException(sprintf('Order numbers for %d are used up.', $year));
        }

        return self::format($year, $value);
    }

    public static function format(int $year, int $value): string
    {
        return sprintf('%04d%06d', $year, $value);
    }

    /**
     * Locks the sequence row (creating it first) and adds one.
     */
    private function increment(string $name, int $year): int
    {
        $now = Time::now()->toDateTimeString();

        // A no-op when the row exists; when two transactions race to create
        // it, the second waits on the unique key and then ignores.
        $this->db->table('sequences')->ignore()->insert([
            'name'       => $name,
            'year'       => $year,
            'last_value' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // last_value is quoted: MySQL 8 reserves it (a window function)
        $result = $this->db->query(
            'SELECT id, ' . $this->db->escapeIdentifiers('last_value') . ' FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable('sequences'))
            . ' WHERE name = ? AND year = ? FOR UPDATE',
            [$name, $year],
        );
        $row = $result instanceof BaseResult ? $result->getRowArray() : null;

        if ($row === null) {
            throw new LogicException(sprintf('Sequence %s/%d is missing.', $name, $year));
        }

        $value = (int) $row['last_value'] + 1;

        $this->db->table('sequences')
            ->where('id', (int) $row['id'])
            ->update(['last_value' => $value, 'updated_at' => $now]);

        return $value;
    }
}
