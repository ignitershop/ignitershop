<?php

declare(strict_types=1);

namespace IgniterShop\Orders\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * An order is a snapshot: amounts, addresses and method names are copied
 * here when it is placed and never read from live data again.
 *
 * - currency: the currency the order was placed in (ISO 4217), so its
 *   amounts keep their meaning if the shop's currency ever changes;
 * - discounts: the discounts applied (name, code, type, goods gross,
 *   waived shipping and the goods part per VAT rate), so invoices repeat
 *   exactly what the order charged;
 * - seller_vat_payer: whether the seller was a VAT payer when the order
 *   was placed, so a later change of the seller's VAT ID never alters it;
 * - pickup_point: the pickup point the parcel goes to, for shipping
 *   methods whose driver needs one; null for delivery to an address;
 * - tracking_number / tracking_url: the parcel tracking the customer sees
 *   (order page, "shipped" e-mail).
 *
 * Also adds the foreign key of carts.order_id, which the Cart domain
 * created without one because orders did not exist yet.
 *
 * @internal
 */
final class CreateOrdersTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $money = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0];

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'            => ['type' => 'CHAR', 'constraint' => 26, 'comment' => 'ULID; the only order id in URLs'],
            'number'               => ['type' => 'VARCHAR', 'constraint' => 16],
            'customer_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'email'                => ['type' => 'VARCHAR', 'constraint' => 254],
            'phone'                => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'payment_status'       => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'locale'               => ['type' => 'VARCHAR', 'constraint' => 8],
            'currency'             => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'EUR'],
            'subtotal_gross'       => $money,
            'discount_gross'       => $money,
            'discounts'            => ['type' => 'JSON', 'null' => true],
            'shipping_gross'       => $money,
            'payment_fee_gross'    => $money,
            'total_gross'          => $money,
            'total_vat'            => $money,
            'vat_breakdown'        => ['type' => 'JSON'],
            'seller_vat_payer'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'billing_address'      => ['type' => 'JSON'],
            'shipping_address'     => ['type' => 'JSON', 'null' => true],
            'pickup_point'         => ['type' => 'JSON', 'null' => true],
            'shipping_method_code' => ['type' => 'VARCHAR', 'constraint' => 64],
            'shipping_method_name' => ['type' => 'VARCHAR', 'constraint' => 191],
            'tracking_number'      => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'tracking_url'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'payment_method_code'  => ['type' => 'VARCHAR', 'constraint' => 64],
            'payment_method_name'  => ['type' => 'VARCHAR', 'constraint' => 191],
            'coupon_code'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'note'                 => ['type' => 'TEXT', 'null' => true],
            'terms_version'        => ['type' => 'VARCHAR', 'constraint' => 64],
            'terms_accepted_at'    => ['type' => 'DATETIME'],
            'ip_address'           => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'placed_at'            => ['type' => 'DATETIME'],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('number');
        $this->forge->addKey('customer_id');
        $this->forge->addKey('user_id');
        $this->forge->addKey('email');
        $this->forge->addKey(['status', 'placed_at']);
        $this->forge->addKey('payment_status');
        $this->forge->addKey('placed_at');
        // The dashboard's unpaid bank transfers: pending payment by a given method.
        $this->forge->addKey(['payment_status', 'payment_method_code'], false, false, 'orders_payment_status_payment_method_code');
        // Orders are kept for the statutory period: a customer with orders
        // is anonymised, never deleted.
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('orders');

        // Named carts_order_id_foreign, the name down() drops.
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'SET NULL');
        $this->forge->processIndexes('carts');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropForeignKey('carts', 'carts_order_id_foreign');
        $this->forge->dropTable('orders', true);
    }
}
