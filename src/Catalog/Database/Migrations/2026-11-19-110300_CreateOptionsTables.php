<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Options (Size, Colour), their values (M, Red) and which values make up a
 * variant.
 *
 * @internal
 */
final class CreateOptionsTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'position'   => ['type' => 'INT', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('options');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'option_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'     => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 191],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['option_id', 'locale']);
        $this->forge->addForeignKey('option_id', 'options', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('option_translations');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'option_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'swatch'     => ['type' => 'CHAR', 'constraint' => 7, 'null' => true],
            'position'   => ['type' => 'INT', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['option_id', 'code']);
        // RESTRICT: an option whose values still exist must not vanish;
        // its values have to be removed (and freed from variants) first.
        $this->forge->addForeignKey('option_id', 'options', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('option_values');

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'option_value_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'          => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'            => ['type' => 'VARCHAR', 'constraint' => 191],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['option_value_id', 'locale']);
        $this->forge->addForeignKey('option_value_id', 'option_values', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('option_value_translations');

        $this->forge->addField([
            'variant_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'option_value_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['variant_id', 'option_value_id']);
        $this->forge->addKey('option_value_id');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'CASCADE');
        // RESTRICT: a value a variant is made of must not disappear from it.
        $this->forge->addForeignKey('option_value_id', 'option_values', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('variant_option_values');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('variant_option_values', true);
        $this->forge->dropTable('option_value_translations', true);
        $this->forge->dropTable('option_values', true);
        $this->forge->dropTable('option_translations', true);
        $this->forge->dropTable('options', true);
    }
}
