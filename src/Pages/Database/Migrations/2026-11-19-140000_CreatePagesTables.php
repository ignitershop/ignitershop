<?php

declare(strict_types=1);

namespace IgniterShop\Pages\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Content pages, their translations and the published versions of their
 * bodies (an order references the terms version the customer accepted).
 *
 * @internal
 */
final class CreatePagesTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            // Stable key the code refers to a page by (terms, privacy, …);
            // null for an ordinary content page.
            'code'           => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'is_published'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'show_in_footer' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'position'       => ['type' => 'INT', 'default' => 0],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->addKey(['is_published', 'show_in_footer', 'position']);
        $this->forge->createTable('pages');

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'page_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'           => ['type' => 'VARCHAR', 'constraint' => 5],
            'title'            => ['type' => 'VARCHAR', 'constraint' => 191],
            'slug'             => ['type' => 'VARCHAR', 'constraint' => 191],
            'body'             => ['type' => 'MEDIUMTEXT', 'null' => true],
            'meta_title'       => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'meta_description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['page_id', 'locale']);
        $this->forge->addUniqueKey(['locale', 'slug']);
        $this->forge->addForeignKey('page_id', 'pages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('page_translations');

        // One row per locale of each version; the locales of a version share
        // its number. Rows are only ever inserted.
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'page_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'       => ['type' => 'VARCHAR', 'constraint' => 5],
            'version'      => ['type' => 'INT', 'unsigned' => true],
            'title'        => ['type' => 'VARCHAR', 'constraint' => 191],
            'body'         => ['type' => 'MEDIUMTEXT', 'null' => true],
            'published_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['page_id', 'version', 'locale']);
        $this->forge->addForeignKey('page_id', 'pages', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('page_versions');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('page_versions', true);
        $this->forge->dropTable('page_translations', true);
        $this->forge->dropTable('pages', true);
    }
}
