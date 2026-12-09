<?php

declare(strict_types=1);

namespace IgniterShop\Wishlist\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Wishlists and the products on them.
 *
 * A list belongs to an account (`user_id`, one per account, deleted with
 * the account) or to a guest, found through a cookie holding its ULID
 * (`public_id`). An item is one product, with the variant the visitor
 * looked at when saving it if there was a choice; a deleted variant only
 * clears that hint.
 *
 * @internal
 */
final class CreateWishlistsTables extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'  => ['type' => 'CHAR', 'constraint' => 26, 'comment' => 'ULID; the only list id that leaves the server'],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'comment' => 'Null for a guest list'],
            'locale'     => ['type' => 'VARCHAR', 'constraint' => 10, 'comment' => 'Language of the last change, used for e-mails'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('user_id');
        $this->forge->addKey('updated_at');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('wishlists');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'wishlist_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'product_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'variant_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['wishlist_id', 'product_id']);
        $this->forge->addKey(['product_id', 'created_at']);
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('wishlist_id', 'wishlists', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('wishlist_items');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('wishlist_items', true);
        $this->forge->dropTable('wishlists', true);
    }
}
