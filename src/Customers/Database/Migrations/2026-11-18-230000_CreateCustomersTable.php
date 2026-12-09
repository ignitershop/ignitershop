<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The person who buys. A guest is a customer without a Shield user.
 *
 * E-mail is unique among non-deleted customers, which the service enforces:
 * a unique index would also count soft-deleted rows.
 *
 * The business ids hold any country's formats: 20 characters, the longest
 * GenericBusinessIdFormat lets through.
 *
 * @internal
 */
final class CreateCustomersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'email'                => ['type' => 'VARCHAR', 'constraint' => 254],
            'first_name'           => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'last_name'            => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'phone'                => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'company_name'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'company_id'           => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'tax_id'               => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'vat_id'               => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'marketing_consent_at' => ['type' => 'DATETIME', 'null' => true],
            'anonymised_at'        => ['type' => 'DATETIME', 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('user_id');
        $this->forge->addKey('email');
        // The admin customer search looks up a company ID by prefix.
        $this->forge->addKey('company_id', false, false, 'customers_company_id');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('customers');
    }

    public function down(): void
    {
        $this->forge->dropTable('customers', true);
    }
}
