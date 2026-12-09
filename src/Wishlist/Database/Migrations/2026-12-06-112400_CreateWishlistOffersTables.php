<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Discount offers made from the wishlist insights, and the customers each
 * one was e-mailed to.
 *
 * An offer is a coupon (a row in `discounts`) for one product. A recipient
 * row is written when the e-mail is queued (unique per offer and customer,
 * so nobody gets the same offer twice) and `sent_at` once it went out.
 *
 * @internal
 */
final class CreateWishlistOffersTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'product_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'discount_id' => ['type' => 'INT', 'unsigned' => true],
            'emailed'     => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0, 'comment' => 'Whether the staff chose to e-mail it'],
            'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('product_id');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('discount_id', 'discounts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('wishlist_offers');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'offer_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'customer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'locale'      => ['type' => 'VARCHAR', 'constraint' => 10],
            'sent_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['offer_id', 'customer_id']);
        $this->forge->addKey('customer_id');
        $this->forge->addForeignKey('offer_id', 'wishlist_offers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('wishlist_offer_recipients');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('wishlist_offer_recipients', true);
        $this->forge->dropTable('wishlist_offers', true);
    }
}
