<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * order_items.lead_time_days: the lead time (working days) of a made-to-order
 * line when the order was placed, copied from the variant like
 * is_made_to_measure, so editing the catalog later does not move the dispatch
 * date of an order already placed. Null for a line without one; existing
 * lines stay null and keep following the shop-wide dispatch time.
 *
 * @internal
 */
final class AddLeadTimeToOrderItems extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addColumn('order_items', [
            'lead_time_days' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'null'     => true,
                'after'    => 'is_made_to_measure',
                'comment'  => 'Working days a made-to-order line takes, as when the order was placed',
            ],
        ]);
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropColumn('order_items', 'lead_time_days');
    }
}
