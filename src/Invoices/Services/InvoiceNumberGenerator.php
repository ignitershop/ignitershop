<?php

declare(strict_types=1);

namespace IgniterShop\Invoices\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\I18n\Time;
use DateTimeInterface;
use IgniterShop\Invoices\Config\Invoices as InvoicesConfig;
use IgniterShop\Invoices\Enums\InvoiceType;
use LogicException;
use OverflowException;

/**
 * Invoice and credit note numbers: a prefix, the year and six digits,
 * counted per type and year (INV2026000001, INV2026000002, …; CN2026000001
 * for the first credit note). The series are rows of the Orders `sequences`
 * table (`invoices`, `credit_notes`), separate from the order numbers.
 *
 * Same locking as OrderNumberGenerator: the row is locked with SELECT …
 * FOR UPDATE inside the caller's transaction, so concurrent issues wait
 * in line, and a rolled back issue gives its number back. The series
 * stays unbroken, as invoicing rules commonly require.
 *
 * @internal
 */
final readonly class InvoiceNumberGenerator
{
    /**
     * Highest counter value per year: six digits.
     */
    public const int MAX_PER_YEAR = 999_999;

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private BaseConnection $db;

    private InvoicesConfig $config;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null, ?InvoicesConfig $config = null)
    {
        $this->db     = $db ?? db_connect();
        $this->config = $config ?? config(InvoicesConfig::class);
    }

    /**
     * The next number of the type's series. Must run inside a transaction.
     *
     * @throws LogicException    outside a transaction (the lock would be released at once)
     * @throws OverflowException when a year runs out of numbers
     */
    public function next(InvoiceType $type, ?DateTimeInterface $at = null): string
    {
        if ($this->db->transDepth === 0) {
            throw new LogicException('Invoice numbers are allocated inside a transaction.');
        }

        $year  = (int) ($at ?? Time::now())->format('Y');
        $value = $this->increment($type->sequence(), $year);

        if ($value > self::MAX_PER_YEAR) {
            throw new OverflowException(sprintf('%s numbers for %d are used up.', $type->value, $year));
        }

        return self::format($this->config->numberPrefixes[$type->value] ?? '', $year, $value);
    }

    public static function format(string $prefix, int $year, int $value): string
    {
        return sprintf('%s%04d%06d', $prefix, $year, $value);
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
