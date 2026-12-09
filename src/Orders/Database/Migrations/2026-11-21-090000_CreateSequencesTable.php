<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Number series, one row per name and year. OrderNumberGenerator locks the
 * row with SELECT … FOR UPDATE, so two orders never get the same number.
 *
 * @internal
 */
final class CreateSequencesTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 32],
            'year'       => ['type' => 'SMALLINT', 'unsigned' => true],
            'last_value' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['name', 'year']);
        $this->forge->createTable('sequences');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('sequences', true);
    }
}
