<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Names of tax classes per language, set in the admin.
 *
 * A class is its `code`: tax_classes holds one row per dated rate, so the
 * names hang on the code and not on a row. That is also why there is no
 * foreign key (tax_classes.code is not unique); the admin service removes
 * the names together with the class.
 *
 * @internal
 */
final class CreateTaxClassTranslationsTable extends Migration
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
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'comment'    => 'tax_classes.code',
            ],
            'locale' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['code', 'locale']);
        $this->forge->createTable('tax_class_translations');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('tax_class_translations', true);
    }
}
