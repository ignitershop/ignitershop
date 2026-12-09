<?php

declare(strict_types=1);

namespace IgniterShop\Audit\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Who did what, append-only. `changes` holds the changed fields as
 * {field: {from, to}} JSON, with secrets redacted. user_id is null for the
 * system (a webhook, a job) and becomes null when the user is deleted.
 *
 * @internal
 */
final class CreateAuditLogsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'subject_type' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'subject_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'changes'      => ['type' => 'JSON', 'null' => true],
            'ip_address'   => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['subject_type', 'subject_id']);
        $this->forge->addKey(['user_id', 'created_at']);
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('audit_logs');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('audit_logs', true);
    }
}
