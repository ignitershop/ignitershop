<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Every change of a variant's stock, append-only: written by
 * IgniterShop\Catalog\Services\StockService in the same transaction as the
 * change. `change` is signed, `stock_after` is the stock right after it.
 * reference_type/reference_id point at what caused it (e.g. an order),
 * reference_label is what the admin shows for it (the order number).
 *
 * @internal
 */
final class CreateStockMovementsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'variant_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'change'          => ['type' => 'INT'],
            'stock_after'     => ['type' => 'INT'],
            'reason'          => ['type' => 'VARCHAR', 'constraint' => 32],
            'reference_type'  => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'reference_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reference_label' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'note'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['variant_id', 'id']);
        $this->forge->addKey(['reference_type', 'reference_id']);
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('stock_movements');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('stock_movements', true);
    }
}
