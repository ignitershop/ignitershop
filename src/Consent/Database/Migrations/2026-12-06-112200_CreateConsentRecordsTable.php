<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Proof of consent (GDPR art. 7(1)): every choice a visitor made, under the
 * random id kept in their consent cookie. No IP address or user agent: the
 * id, the version of the banner, the choices and the time are enough to
 * show what was agreed to and when.
 *
 * @internal
 */
final class CreateConsentRecordsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'consent_id' => ['type' => 'CHAR', 'constraint' => 26, 'comment' => 'ULID kept in the consent cookie'],
            'version'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'analytics'  => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'marketing'  => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('consent_id');
        $this->forge->addKey('created_at');
        $this->forge->createTable('consent_records');
    }

    public function down(): void
    {
        $this->forge->dropTable('consent_records', true);
    }
}
