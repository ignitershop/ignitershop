<?php

declare(strict_types=1);

namespace IgniterShop\Inquiries\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Requests and the seller's quote on each (one quote per request, revised
 * in place: quote_revision counts the versions sent). Numbered Q2026000001
 * from the `inquiries` sequence.
 *
 * Every request is stored with the key of its type (InquiryRequests); the
 * platform registers none, so `type` has no default. What a type asks for
 * is one JSON column, `details` (InquiryTypeInterface::details()), so a
 * type, an add-on's included, needs no columns of its own. variant_id is
 * the chosen variant, so the quote form can start from its price; it
 * becomes null when the variant is deleted, variant_label stays as the
 * snapshot.
 *
 * Also adds the
 * foreign keys of cart_items.inquiry_id and order_items.inquiry_id, which
 * the Cart and Orders domains created without one.
 *
 * @internal
 */
final class CreateInquiriesTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'public_id'         => ['type' => 'CHAR', 'constraint' => 26],
            'number'            => ['type' => 'VARCHAR', 'constraint' => 20],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'new'],
            'type'              => ['type' => 'VARCHAR', 'constraint' => 20],
            'product_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'product_name'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Snapshot in the customer\'s language'],
            'variant_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'variant_label'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Chosen variant, snapshot'],
            'quantity'          => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
            'details'           => ['type' => 'JSON', 'null' => true, 'comment' => 'What the request type asks for'],
            'note'              => ['type' => 'TEXT', 'null' => true],
            'photos'            => ['type' => 'JSON', 'null' => true, 'comment' => 'Paths under Inquiries::$photoPath'],
            'name'              => ['type' => 'VARCHAR', 'constraint' => 191],
            'email'             => ['type' => 'VARCHAR', 'constraint' => 254],
            'phone'             => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'locale'            => ['type' => 'VARCHAR', 'constraint' => 5],
            'ip_address'        => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'submitted_at'      => ['type' => 'DATETIME'],
            'price_gross'       => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'comment' => 'Quoted unit price, euro cents incl. VAT'],
            'tax_class_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'production_days'   => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'comment' => 'Working days'],
            'valid_until'       => ['type' => 'DATE', 'null' => true, 'comment' => 'Last day the quote can be accepted'],
            'quote_message'     => ['type' => 'TEXT', 'null' => true],
            'quote_revision'    => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'quoted_at'         => ['type' => 'DATETIME', 'null' => true],
            'quoted_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'accepted_at'       => ['type' => 'DATETIME', 'null' => true],
            'decline_message'   => ['type' => 'TEXT', 'null' => true],
            'status_changed_at' => ['type' => 'DATETIME', 'null' => true],
            'order_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'ordered_at'        => ['type' => 'DATETIME', 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('number');
        $this->forge->addKey(['status', 'submitted_at']);
        $this->forge->addKey('valid_until');
        $this->forge->addKey('email');
        $this->forge->addKey(['type', 'submitted_at'], false, false, 'inquiries_type_submitted_at');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('variant_id', 'product_variants', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('quoted_by', config('Auth')->tables['users'], 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('tax_class_id', 'tax_classes', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('inquiries');

        // A quote line goes with its quote; an ordered line keeps its snapshot.
        $this->forge->addForeignKey('inquiry_id', 'inquiries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->processIndexes('cart_items');

        $this->forge->addForeignKey('inquiry_id', 'inquiries', 'id', 'CASCADE', 'SET NULL');
        $this->forge->processIndexes('order_items');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropForeignKey('order_items', 'order_items_inquiry_id_foreign');
        $this->forge->dropForeignKey('cart_items', 'cart_items_inquiry_id_foreign');
        $this->forge->dropTable('inquiries', true);
    }
}
