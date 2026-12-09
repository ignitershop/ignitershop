<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Every change of an order's status or payment status, oldest first.
 * from_status is null for the first row, written when the order is placed.
 *
 * @internal
 */
final class CreateOrderStatusHistoryTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'field'       => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'status', 'comment' => 'status or payment_status'],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
            'to_status'   => ['type' => 'VARCHAR', 'constraint' => 16],
            'note'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('order_id');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('order_status_history');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('order_status_history', true);
    }
}
