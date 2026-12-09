<?php

declare(strict_types=1);

namespace IgniterShop\Media\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Stored files of every kind of owner: `source` names the owner's kind
 * (e.g. `product`) and `source_id` its row, so there is no foreign key to
 * the owner. `file_key` is the file's place in the store, never a user's
 * input. A row is deleted together with its file, so there is no
 * soft delete: a kept row would point at nothing.
 *
 * @internal
 */
final class CreateMediaTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'     => ['type' => 'CHAR', 'constraint' => 26],
            'source'        => ['type' => 'VARCHAR', 'constraint' => 50],
            'source_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'file_key'      => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime'          => ['type' => 'VARCHAR', 'constraint' => 127],
            'size'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'is_public'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'position'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'uploaded_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('file_key');
        $this->forge->addKey(['source', 'source_id', 'position']);
        $this->forge->addForeignKey('uploaded_by', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('media');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('media', true);
    }
}
