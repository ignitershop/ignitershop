<?php

declare(strict_types=1);

namespace IgniterShop\Shipping\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Cart constraints every shipping method can have, whatever its driver:
 * order value range, heaviest cart and destination countries. NULL means
 * no limit.
 *
 * @internal
 */
final class CreateShippingMethodsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'            => ['type' => 'VARCHAR', 'constraint' => 50],
            'driver'          => ['type' => 'VARCHAR', 'constraint' => 255],
            'price_gross'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'free_from_gross' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'min_order_gross' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'max_order_gross' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'max_weight_g'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'countries'       => ['type' => 'JSON', 'null' => true],
            'config'          => ['type' => 'JSON', 'null' => true],
            'is_active'       => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
            'position'        => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->addKey(['is_active', 'position']);
        $this->forge->createTable('shipping_methods');

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'shipping_method_id' => ['type' => 'INT', 'unsigned' => true],
            'locale'             => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 100],
            'description'        => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['shipping_method_id', 'locale']);
        $this->forge->addForeignKey('shipping_method_id', 'shipping_methods', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('shipping_method_translations');
    }

    public function down(): void
    {
        $this->forge->dropTable('shipping_method_translations', true);
        $this->forge->dropTable('shipping_methods', true);
    }
}
