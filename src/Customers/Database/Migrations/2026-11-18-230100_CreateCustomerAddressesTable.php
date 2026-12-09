<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Saved billing and shipping addresses. Orders copy the address they use, so
 * nothing else references these rows. An address has no built-in country:
 * every address says where it is.
 *
 * @internal
 */
final class CreateCustomerAddressesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'customer_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'type'         => ['type' => 'VARCHAR', 'constraint' => 16],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'company'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'street'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'city'         => ['type' => 'VARCHAR', 'constraint' => 100],
            'zip'          => ['type' => 'VARCHAR', 'constraint' => 16],
            'country_code' => ['type' => 'CHAR', 'constraint' => 2],
            'phone'        => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'is_default'   => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['customer_id', 'type']);
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('customer_addresses');
    }

    public function down(): void
    {
        $this->forge->dropTable('customer_addresses', true);
    }
}
