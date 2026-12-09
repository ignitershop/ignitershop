<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * - pickup_point: the pickup point the customer chose for a shipping
 *   method that needs one (CartService::setPickupPoint()), as JSON;
 * - locale: the language the visitor shopped in, for the reminder e-mail;
 * - marketing_consent_at: when the visitor ticked the marketing consent at
 *   checkout (null when not, or when it was unticked again);
 * - reminder_sent_at / reminder_count: the last abandoned cart reminder
 *   and how many went (docs/cart-reminders.md).
 *
 * The foreign key of order_id comes with the Orders domain
 * (CreateOrdersTable), which is created later.
 *
 * @internal
 */
final class CreateCartsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'            => ['type' => 'CHAR', 'constraint' => 26, 'comment' => 'ULID; the only cart id that leaves the server'],
            'customer_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'email'                => ['type' => 'VARCHAR', 'constraint' => 254, 'null' => true],
            'locale'               => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'marketing_consent_at' => ['type' => 'DATETIME', 'null' => true],
            'coupon_code'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'shipping_method_code' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'payment_method_code'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'shipping_address'     => ['type' => 'JSON', 'null' => true],
            'pickup_point'         => ['type' => 'JSON', 'null' => true],
            'billing_address'      => ['type' => 'JSON', 'null' => true],
            'order_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'Set at checkout; the foreign key comes with the Orders module'],
            'reminder_sent_at'     => ['type' => 'DATETIME', 'null' => true],
            'reminder_count'       => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addKey('customer_id');
        $this->forge->addKey('user_id');
        $this->forge->addKey('order_id');
        $this->forge->addKey('updated_at');
        $this->forge->addKey('reminder_sent_at', false, false, 'carts_reminder_sent_at');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('carts');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('carts', true);
    }
}
