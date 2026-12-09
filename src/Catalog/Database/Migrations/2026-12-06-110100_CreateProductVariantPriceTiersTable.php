<?php

declare(strict_types=1);

namespace IgniterShop\Catalog\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Quantity prices of a variant: from min_quantity pieces on, each costs
 * price_gross (cents with VAT). Below the lowest tier the variant's own
 * price applies.
 *
 * @internal
 */
final class CreateProductVariantPriceTiersTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'variant_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'min_quantity' => ['type' => 'INT', 'unsigned' => true],
            'price_gross'  => ['type' => 'INT', 'unsigned' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['variant_id', 'min_quantity']);
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_variant_price_tiers');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_variant_price_tiers', true);
    }
}
