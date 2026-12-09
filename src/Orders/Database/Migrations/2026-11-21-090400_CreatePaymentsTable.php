<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Payments and refunds of an order. A refund references the payment it
 * returns (parent_id). payload keeps what the driver returned when the
 * payment was started (offline instructions, gateway data).
 *
 * @internal
 */
final class CreatePaymentsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payment_method_code' => ['type' => 'VARCHAR', 'constraint' => 64],
            'type'                => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'payment'],
            'parent_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'amount'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'provider_reference'  => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'payload'             => ['type' => 'JSON', 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('order_id');
        $this->forge->addKey('parent_id');
        $this->forge->addKey('provider_reference');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('parent_id', 'payments', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('payments');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('payments', true);
    }
}
