<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * What still points at rows of tax_classes.
 *
 * The Tax domain does not know who uses it (products, price quotes, an
 * installation's own tables), so it asks the database: every foreign key
 * on tax_classes.id counts. Orders and invoices keep the rate itself and
 * no reference, so they never stand in the way.
 *
 * @internal
 */
final class TaxClassUsage
{
    private const string TABLE = 'tax_classes';

    /**
     * @var BaseConnection<object|resource, object|resource>
     */
    private readonly BaseConnection $db;

    /**
     * @var list<array{table: string, column: string}>|null
     */
    private ?array $references = null;

    /**
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * How many rows of other tables point at any of these tax_classes rows.
     *
     * @param list<int> $ids
     */
    public function count(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $count = 0;

        foreach ($this->references() as $reference) {
            $count += (int) $this->db->table($reference['table'])->whereIn($reference['column'], $ids)->countAllResults();
        }

        return $count;
    }

    /**
     * Columns with a foreign key on tax_classes.id.
     *
     * @return list<array{table: string, column: string}>
     */
    public function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        $prefix           = $this->db->getPrefix();
        $this->references = [];

        foreach ($this->db->listTables() as $table) {
            $name = $prefix !== '' && str_starts_with((string) $table, $prefix) ? substr((string) $table, strlen($prefix)) : (string) $table;

            foreach ($this->db->getForeignKeyData($name) as $key) {
                if ($key->foreign_table_name !== $prefix . self::TABLE) {
                    continue;
                }

                foreach ((array) $key->column_name as $index => $column) {
                    if (((array) $key->foreign_column_name)[$index] === 'id') {
                        $this->references[] = ['table' => $name, 'column' => (string) $column];
                    }
                }
            }
        }

        return $this->references;
    }
}
