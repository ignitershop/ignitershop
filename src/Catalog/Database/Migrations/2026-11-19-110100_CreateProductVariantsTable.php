<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * @internal
 */
final class CreateProductVariantsTable extends Migration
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
            'product_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'sku' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
            ],
            'gtin' => [
                'type'       => 'VARCHAR',
                'constraint' => 14,
                'null'       => true,
            ],
            'price_gross' => [
                'type'     => 'INT',
                'unsigned' => true,
                'comment'  => 'Euro cents, VAT included',
            ],
            'compare_at_price_gross' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
                'comment'  => 'Euro cents, VAT included; the struck-through price of a discount',
            ],
            'stock_on_hand' => [
                'type'    => 'INT',
                'default' => 0,
                'comment' => 'Signed, so a backorder can take it below zero',
            ],
            'track_stock' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'allow_backorder' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'availability' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'in_stock',
            ],
            'lead_time_days' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'weight_g' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'is_default' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'position' => [
                'type'    => 'INT',
                'default' => 0,
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('sku');
        $this->forge->addKey('product_id');
        $this->forge->addKey(['track_stock', 'stock_on_hand'], false, false, 'product_variants_track_stock_stock_on_hand');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_variants');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_variants', true);
    }
}
