<?php

declare(strict_types=1);

namespace IgniterShop\Returns\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use Override;

/**
 * Photos of a complaint, several per complaint (Returns::$photoMaxCount).
 * Until now a complaint had one in `complaints.photo_path`; every such
 * photo is copied here, and the old column stays (it still holds the first
 * photo of a complaint, so a rollback or an old view loses nothing).
 *
 * Both directions can run again: up() creates the table only when it is
 * missing and copies only what is not copied yet; down() copies the first
 * photo of each complaint back before it drops the table.
 *
 * @internal
 */
final class CreateComplaintPhotosTable extends Migration
{
    #[Override]
    public function up(): void
    {
        if (! $this->connection()->tableExists('complaint_photos')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'complaint_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'path'         => ['type' => 'VARCHAR', 'constraint' => 100, 'comment' => 'relative to Returns::$photoPath'],
                'position'     => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['complaint_id', 'position']);
            $this->forge->addForeignKey('complaint_id', 'complaints', 'id', 'CASCADE', 'CASCADE', 'complaint_photos_complaint_id_foreign');
            $this->forge->createTable('complaint_photos');
        }

        $this->backfill();
    }

    #[Override]
    public function down(): void
    {
        if ($this->connection()->tableExists('complaint_photos')) {
            $photos     = $this->connection()->prefixTable('complaint_photos');
            $complaints = $this->connection()->prefixTable('complaints');

            // The first photo of each complaint goes back to the old column
            // (a photo added after the migration is not there yet).
            $this->connection()->query(
                "UPDATE {$complaints} c
                 JOIN {$photos} p ON p.id = (
                     SELECT p2.id FROM {$photos} p2 WHERE p2.complaint_id = c.id ORDER BY p2.position ASC, p2.id ASC LIMIT 1
                 )
                 SET c.photo_path = p.path",
            );
        }

        $this->forge->dropTable('complaint_photos', true);
    }

    /**
     * Copies each complaint's `photo_path` into the table as its first
     * photo, unless that path is already there.
     */
    public function backfill(): void
    {
        $photos     = $this->connection()->prefixTable('complaint_photos');
        $complaints = $this->connection()->prefixTable('complaints');

        $this->connection()->query(
            "INSERT INTO {$photos} (complaint_id, path, position, created_at, updated_at)
             SELECT c.id, c.photo_path, 0, COALESCE(c.created_at, NOW()), COALESCE(c.created_at, NOW())
             FROM {$complaints} c
             WHERE c.photo_path IS NOT NULL AND c.photo_path <> ''
               AND NOT EXISTS (SELECT 1 FROM {$photos} p WHERE p.complaint_id = c.id AND p.path = c.photo_path)",
        );
    }

    /**
     * @return BaseConnection<object|resource, object|resource>
     */
    private function connection(): BaseConnection
    {
        assert($this->db instanceof BaseConnection);

        return $this->db;
    }
}
