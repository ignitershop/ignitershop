<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Photos a customer added to a review (Config\ReviewPhotos). They are
 * shown only with an approved review and go with it when it is deleted.
 *
 * @internal
 */
final class CreateReviewPhotosTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'review_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'path'       => ['type' => 'VARCHAR', 'constraint' => 64, 'comment' => 'random file stem, see ImageProcessor'],
            'width'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'height'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'has_webp'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'position'   => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['review_id', 'position']);
        $this->forge->addForeignKey('review_id', 'reviews', 'id', 'CASCADE', 'CASCADE', 'review_photos_review_id_foreign');
        $this->forge->createTable('review_photos');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('review_photos', true);
    }
}
