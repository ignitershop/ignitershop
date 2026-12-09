<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Lines of an order with everything copied from the catalog. variant_id is
 * only a reference for stock and reports; it becomes null when the variant
 * is deleted, the line stays as it was.
 *
 * - personalization: what the line is personalised with (e.g. a text to
 *   print from an accepted quote), copied verbatim from the cart line;
 * - vat_rate: null when the seller was no VAT payer (unlike a 0 % rate);
 * - discount_gross: what discounts took off the line, for refunds of
 *   single items;
 * - is_made_to_measure: whether the product was made to measure when the
 *   order was placed (no right of withdrawal);
 * - inquiry_id: the quote the line was ordered from, unique, so one quote
 *   is ordered at most once. Its foreign key comes with the Inquiries
 *   domain (CreateInquiriesTable), which is created later.
 *
 * @internal
 */
final class CreateOrderItemsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'variant_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'sku'                => ['type' => 'VARCHAR', 'constraint' => 64],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 255],
            'variant_label'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'personalization'    => ['type' => 'TEXT', 'null' => true],
            'unit_price_gross'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'quantity'           => ['type' => 'SMALLINT', 'unsigned' => true],
            'vat_rate'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'line_total_gross'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'line_vat'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'discount_gross'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'comment' => 'Euro cents, VAT included'],
            'stock_deducted'     => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0, 'comment' => '1 when placing took the pieces from stock; cancelling puts them back'],
            'is_made_to_measure' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'inquiry_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'Quote the line was ordered from; the foreign key comes with the Inquiries module'],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('inquiry_id', 'order_items_inquiry_id');
        $this->forge->addKey('order_id');
        $this->forge->addKey('variant_id');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('order_items');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('order_items', true);
    }
}
