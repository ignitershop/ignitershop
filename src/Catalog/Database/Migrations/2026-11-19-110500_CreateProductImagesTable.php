<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * @internal
 */
final class CreateProductImagesTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'product_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'variant_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'comment'    => 'Set when the image shows one variant (a colour); NULL for the whole product',
            ],
            'path'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'alt'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'kind'       => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'photo', 'comment' => 'photo or render'],
            'width'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0, 'comment' => 'Pixels of the processed original'],
            'height'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'has_webp'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'comment' => 'Whether WebP renditions were written next to the JPEG ones'],
            'position'   => ['type' => 'INT', 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['product_id', 'position']);
        $this->forge->addKey('variant_id');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        // SET NULL: deleting a variant keeps its images on the product.
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('product_images');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_images', true);
    }
}
