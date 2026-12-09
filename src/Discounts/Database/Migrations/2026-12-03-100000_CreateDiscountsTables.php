<?php

declare(strict_types=1);

namespace IgniterShop\Discounts\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Discount rules, their names per locale, the categories or products they
 * are limited to, and their use by orders.
 *
 * `value` is basis points for a percentage (1000 = 10 %), cents for a
 * fixed amount and 0 for free shipping. `code` is stored in upper case and
 * null for an automatic discount. `used_count` is the number of orders that
 * used the rule and is changed only under a row lock (DiscountUsage).
 *
 * @internal
 */
final class CreateDiscountsTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                       => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'                     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'type'                     => ['type' => 'VARCHAR', 'constraint' => 20],
            'value'                    => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'scope'                    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'order'],
            'min_goods_gross'          => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'comment' => 'Euro cents, VAT included'],
            'starts_at'                => ['type' => 'DATETIME', 'null' => true],
            'ends_at'                  => ['type' => 'DATETIME', 'null' => true],
            'usage_limit'              => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'usage_limit_per_customer' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'used_count'               => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'first_order_only'         => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'logged_in_only'           => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'is_active'                => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
            'created_at'               => ['type' => 'DATETIME', 'null' => true],
            'updated_at'               => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->addKey(['is_active', 'code']);
        $this->forge->createTable('discounts');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'discount_id' => ['type' => 'INT', 'unsigned' => true],
            'locale'      => ['type' => 'VARCHAR', 'constraint' => 5],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['discount_id', 'locale']);
        $this->forge->addForeignKey('discount_id', 'discounts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('discount_translations');

        $this->forge->addField([
            'discount_id' => ['type' => 'INT', 'unsigned' => true],
            'category_id' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['discount_id', 'category_id']);
        $this->forge->addForeignKey('discount_id', 'discounts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'categories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('discount_categories');

        $this->forge->addField([
            'discount_id' => ['type' => 'INT', 'unsigned' => true],
            'product_id'  => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['discount_id', 'product_id']);
        $this->forge->addForeignKey('discount_id', 'discounts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('discount_products');

        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'discount_id'    => ['type' => 'INT', 'unsigned' => true],
            'order_id'       => ['type' => 'INT', 'unsigned' => true],
            'code'           => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'amount_gross'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'comment' => 'Euro cents taken off the goods'],
            'shipping_gross' => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'comment' => 'Euro cents taken off shipping'],
            'released_at'    => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Set when the order was cancelled and the use given back'],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['order_id', 'discount_id']);
        $this->forge->addKey(['discount_id', 'released_at']);
        $this->forge->addForeignKey('discount_id', 'discounts', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('discount_usages');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('discount_usages', true);
        $this->forge->dropTable('discount_products', true);
        $this->forge->dropTable('discount_categories', true);
        $this->forge->dropTable('discount_translations', true);
        $this->forge->dropTable('discounts', true);
    }
}
