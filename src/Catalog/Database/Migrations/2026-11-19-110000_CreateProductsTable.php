<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * @internal
 */
final class CreateProductsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'tax_class_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 16,
                'default'    => 'draft',
                'comment'    => 'draft, active, archived',
            ],
            'is_made_to_measure' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'comment'    => 'Made to the customer\'s specification: no right of withdrawal',
            ],
            'position' => [
                'type'    => 'INT',
                'default' => 0,
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('status');
        $this->forge->addKey('tax_class_id');
        // RESTRICT: a tax class in use must not disappear from under products.
        $this->forge->addForeignKey('tax_class_id', 'tax_classes', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('products');

        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'product_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'locale' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
            ],
            'badge' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'slug' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
            ],
            'short_description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'description' => [
                'type' => 'MEDIUMTEXT',
                'null' => true,
            ],
            'specs' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'safety_info' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'care_instructions' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'meta_title' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
            ],
            'meta_description' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['product_id', 'locale']);
        // Slugs are unique per locale, including those of soft-deleted
        // products, so an old URL never starts pointing at something else.
        $this->forge->addUniqueKey(['locale', 'slug']);
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_translations');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_translations', true);
        $this->forge->dropTable('products', true);
    }
}
