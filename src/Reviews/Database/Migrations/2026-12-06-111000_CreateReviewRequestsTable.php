<?php

declare(strict_types=1);

namespace IgniterShop\Reviews\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Orders whose customer was asked for a review (`reviews:request`), so
 * each order is asked once.
 *
 * @internal
 */
final class CreateReviewRequestsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'order_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('order_id');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('review_requests');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('review_requests', true);
    }
}
