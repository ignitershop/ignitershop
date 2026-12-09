<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Product reviews. A review written from an order points at the order line
 * it rates (order_item_id), which makes it a verified purchase; one review
 * per order line. Only approved reviews are shown in the shop.
 * `reviews:prune-photos` deletes the photos of reviews rejected longer than
 * ReviewPhotos::$rejectedPhotoDays ago (rejected_at).
 *
 * @internal
 */
final class CreateReviewsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'     => ['type' => 'CHAR', 'constraint' => 26, 'comment' => 'ULID'],
            'product_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'variant_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'order_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'set for a verified purchase'],
            'customer_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'author_name'   => ['type' => 'VARCHAR', 'constraint' => 60],
            'rating'        => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true],
            'title'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'body'          => ['type' => 'TEXT'],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'variant_label' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'copied from the order line'],
            'reply'         => ['type' => 'TEXT', 'null' => true],
            'replied_at'    => ['type' => 'DATETIME', 'null' => true],
            'locale'        => ['type' => 'VARCHAR', 'constraint' => 8],
            'ip_address'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'approved_at'   => ['type' => 'DATETIME', 'null' => true],
            'rejected_at'   => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('order_item_id');
        $this->forge->addKey(['product_id', 'status', 'created_at']);
        $this->forge->addKey(['status', 'created_at']);
        $this->forge->addKey('variant_id');
        $this->forge->addKey('customer_id');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('order_item_id', 'order_items', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('reviews');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('reviews', true);
    }
}
