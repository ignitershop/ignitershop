<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Complaints (reklamácie): the register of claims under the legal
 * guarantee. Each has a number from the `complaints` sequence
 * (C2026000001), a copy of the complained item and the handling deadline.
 *
 * @internal
 */
final class CreateComplaintsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'          => ['type' => 'CHAR', 'constraint' => 26],
            'number'             => ['type' => 'VARCHAR', 'constraint' => 20],
            'order_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'order_item_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'sku'                => ['type' => 'VARCHAR', 'constraint' => 64],
            'item_name'          => ['type' => 'VARCHAR', 'constraint' => 255],
            'variant_label'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'description'        => ['type' => 'TEXT'],
            'desired_resolution' => ['type' => 'VARCHAR', 'constraint' => 20],
            'photo_path'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'received'],
            'resolution'         => ['type' => 'TEXT', 'null' => true],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 255],
            'email'              => ['type' => 'VARCHAR', 'constraint' => 255],
            'locale'             => ['type' => 'VARCHAR', 'constraint' => 5],
            'ip_address'         => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'submitted_at'       => ['type' => 'DATETIME'],
            'due_at'             => ['type' => 'DATETIME'],
            'resolved_at'        => ['type' => 'DATETIME', 'null' => true],
            'status_changed_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('number');
        $this->forge->addKey('order_id');
        $this->forge->addKey(['status', 'submitted_at']);
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('order_item_id', 'order_items', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('complaints');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('complaints', true);
    }
}
