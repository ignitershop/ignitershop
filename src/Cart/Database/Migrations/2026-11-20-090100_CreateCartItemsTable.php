<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Items store no prices: CartCalculator reads them from the variant every time.
 *
 * A line can be an accepted made-to-measure quote instead of a catalog
 * variant: inquiry_id is set and variant_id is null. Its price is read from
 * the quote every time (Cart::$inquiryLineProvider). One line per quote and
 * cart. The foreign key of inquiry_id comes with the Inquiries domain
 * (CreateInquiriesTable), which is created later.
 *
 * @internal
 */
final class CreateCartItemsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'cart_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'variant_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'inquiry_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'Accepted quote; the foreign key comes with the Inquiries module'],
            'quantity'   => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['cart_id', 'variant_id']);
        $this->forge->addUniqueKey(['cart_id', 'inquiry_id'], 'cart_items_cart_id_inquiry_id');
        $this->forge->addKey('variant_id');
        $this->forge->addForeignKey('cart_id', 'carts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('cart_items');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('cart_items', true);
    }
}
