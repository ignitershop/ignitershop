<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Former slugs of products and categories per locale, so old URLs answer
 * with a 301 to the current one. A former slug is not reserved: another
 * record may take it later, and then the live slug wins.
 *
 * @internal
 */
final class CreateSlugRedirectsTables extends Migration
{
    #[Override]
    public function up(): void
    {
        foreach (['product' => 'products', 'category' => 'categories'] as $owner => $ownerTable) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                $owner . '_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'locale'       => ['type' => 'VARCHAR', 'constraint' => 5],
                'slug'         => ['type' => 'VARCHAR', 'constraint' => 191],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            // One owner per former slug and locale: the latest one to drop it.
            $this->forge->addUniqueKey(['locale', 'slug']);
            $this->forge->addKey($owner . '_id');
            $this->forge->addForeignKey($owner . '_id', $ownerTable, 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable($owner . '_slug_redirects');
        }
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('category_slug_redirects', true);
        $this->forge->dropTable('product_slug_redirects', true);
    }
}
