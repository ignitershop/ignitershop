<?php

declare(strict_types=1);

namespace IgniterShop\Payments\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * allowed_shipping_codes: the shipping methods a payment method can be
 * combined with, a JSON list of shipping method codes, NULL for all.
 *
 * @internal
 */
final class CreatePaymentMethodsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'                   => ['type' => 'VARCHAR', 'constraint' => 50],
            'driver'                 => ['type' => 'VARCHAR', 'constraint' => 255],
            'fee_gross'              => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'allowed_shipping_codes' => ['type' => 'JSON', 'null' => true],
            'config'                 => ['type' => 'JSON', 'null' => true],
            'is_active'              => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
            'position'               => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->addKey(['is_active', 'position']);
        $this->forge->createTable('payment_methods');

        $this->forge->addField([
            'id'                => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'payment_method_id' => ['type' => 'INT', 'unsigned' => true],
            'locale'            => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'              => ['type' => 'VARCHAR', 'constraint' => 100],
            'description'       => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['payment_method_id', 'locale']);
        $this->forge->addForeignKey('payment_method_id', 'payment_methods', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('payment_method_translations');
    }

    public function down(): void
    {
        $this->forge->dropTable('payment_method_translations', true);
        $this->forge->dropTable('payment_methods', true);
    }
}
