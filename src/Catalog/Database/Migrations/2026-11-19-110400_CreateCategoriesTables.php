<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Category tree (parent_id adjacency list), its translations and the
 * product-category pivot.
 *
 * @internal
 */
final class CreateCategoriesTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'parent_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'position'       => ['type' => 'INT', 'default' => 0],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'is_business'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'image_path'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'image_width'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'image_height'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'image_has_webp' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['parent_id', 'position']);
        // RESTRICT: a category with subcategories cannot be deleted until
        // they are moved or deleted first.
        $this->forge->addForeignKey('parent_id', 'categories', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('categories');

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'category_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'           => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 191],
            'slug'             => ['type' => 'VARCHAR', 'constraint' => 191],
            'description'      => ['type' => 'TEXT', 'null' => true],
            'meta_title'       => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'meta_description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['category_id', 'locale']);
        $this->forge->addUniqueKey(['locale', 'slug']);
        $this->forge->addForeignKey('category_id', 'categories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('category_translations');

        $this->forge->addField([
            'product_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'position'    => ['type' => 'INT', 'default' => 0],
            'sort_order'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addPrimaryKey(['product_id', 'category_id']);
        $this->forge->addKey(['category_id', 'position']);
        $this->forge->addKey(['category_id', 'sort_order'], false, false, 'product_categories_category_sort');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'categories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_categories');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_categories', true);
        $this->forge->dropTable('category_translations', true);
        $this->forge->dropTable('categories', true);
    }
}
