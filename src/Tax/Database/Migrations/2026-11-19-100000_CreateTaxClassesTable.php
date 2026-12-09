<?php

declare(strict_types=1);

namespace IgniterShop\Tax\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * @internal
 */
final class CreateTaxClassesTable extends Migration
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
                'comment'    => 'standard, reduced, super_reduced. A rate change is a new row with the same code and a later valid_from.',
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'comment'    => 'Language key, e.g. Tax.classes.standard',
            ],
            'rate' => [
                'type'       => 'DECIMAL',
                'constraint' => '5,2',
                'comment'    => 'Percent, e.g. 23.00',
            ],
            'valid_from' => [
                'type' => 'DATE',
            ],
            'valid_to' => [
                'type'    => 'DATE',
                'null'    => true,
                'comment' => 'Last day the rate applies (inclusive); NULL while in force',
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['code', 'valid_from']);
        $this->forge->createTable('tax_classes');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('tax_classes', true);
    }
}
