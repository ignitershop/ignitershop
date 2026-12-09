<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Withdrawals from the contract submitted through the online withdrawal
 * function. A record is kept as submitted (the items, the reason, when and
 * from where); only the status and the staff's note change afterwards.
 * The refund IBAN is encrypted at rest.
 *
 * @internal
 */
final class CreateWithdrawalsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'         => ['type' => 'CHAR', 'constraint' => 26],
            'order_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'received'],
            'items'             => ['type' => 'JSON'],
            'reason'            => ['type' => 'TEXT', 'null' => true],
            'iban_encrypted'    => ['type' => 'TEXT', 'null' => true],
            'name'              => ['type' => 'VARCHAR', 'constraint' => 255],
            'email'             => ['type' => 'VARCHAR', 'constraint' => 255],
            'locale'            => ['type' => 'VARCHAR', 'constraint' => 5],
            'ip_address'        => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'submitted_at'      => ['type' => 'DATETIME'],
            'resolution'        => ['type' => 'TEXT', 'null' => true],
            'status_changed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addKey('order_id');
        $this->forge->addKey(['status', 'submitted_at']);
        // A withdrawal is a legal record: an order with one cannot be deleted.
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('withdrawals');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('withdrawals', true);
    }
}
