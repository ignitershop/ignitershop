<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Omnibus (EU 2019/2161): every price a variant has had, so a discount can
 * show the lowest price of the 30 days before it.
 *
 * @internal
 */
final class CreatePriceHistoryTable extends Migration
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
            'variant_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'price_gross' => [
                'type'     => 'INT',
                'unsigned' => true,
                'comment'  => 'Euro cents, VAT included',
            ],
            'valid_from' => [
                'type' => 'DATETIME',
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['variant_id', 'valid_from']);
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('price_history');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('price_history', true);
    }
}
