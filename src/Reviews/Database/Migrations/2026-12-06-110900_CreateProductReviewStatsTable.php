<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * The approved reviews of a product counted per star, kept up to date by
 * ReviewStats whenever a review is approved, rejected or added approved,
 * so listings read one row per product instead of aggregating reviews.
 * A product without approved reviews has no row.
 *
 * @internal
 */
final class CreateProductReviewStatsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $count = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0];

        $this->forge->addField([
            'product_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'review_count' => $count,
            'rating_sum'   => $count,
            'rating_1'     => $count,
            'rating_2'     => $count,
            'rating_3'     => $count,
            'rating_4'     => $count,
            'rating_5'     => $count,
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('product_id');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_review_stats');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('product_review_stats', true);
    }
}
