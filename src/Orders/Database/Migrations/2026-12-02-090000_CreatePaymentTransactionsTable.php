<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Every attempt to pay an order through an online gateway, and every
 * refund through it. Not tied to one provider: `payment_method_code` and
 * `driver` say which gateway, `external_id` is its transaction id.
 *
 * A refund row references the payment it returns (`parent_id`). `status`
 * is ours (pending, paid, cancelled, refunded, failed); `raw_status` is
 * the provider's last word. Amounts are in minor units.
 *
 * @internal
 */
final class CreatePaymentTransactionsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'type'                => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'payment'],
            'parent_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'payment_method_code' => ['type' => 'VARCHAR', 'constraint' => 64],
            'driver'              => ['type' => 'VARCHAR', 'constraint' => 191],
            'external_id'         => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'reference'           => ['type' => 'VARCHAR', 'constraint' => 64, 'comment' => 'our payment reference of the order; repeats across attempts and refunds'],
            'amount'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'currency'            => ['type' => 'CHAR', 'constraint' => 3],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'raw_status'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'method'              => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'comment' => 'instrument the payer used, as the gateway names it'],
            'redirect_url'        => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
            'note'                => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'error'               => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'user_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'staff member who made a refund'],
            'paid_at'             => ['type' => 'DATETIME', 'null' => true],
            'refunded_at'         => ['type' => 'DATETIME', 'null' => true],
            'checked_at'          => ['type' => 'DATETIME', 'null' => true, 'comment' => 'last status fetch from the gateway'],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['order_id', 'type', 'status']);
        $this->forge->addKey('parent_id');
        $this->forge->addUniqueKey(['payment_method_code', 'external_id']);
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('parent_id', 'payment_transactions', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('payment_transactions');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('payment_transactions', true);
    }
}
