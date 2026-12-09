<?php

declare(strict_types=1);

namespace IgniterShop\Cart\Database\Migrations;

use CodeIgniter\Database\Migration;
use Override;

/**
 * Addresses that unsubscribed from cart reminders, stored only as the
 * SHA-256 of the normalised address (ReminderOptouts::hash()), so the list
 * holds no readable e-mail address.
 *
 * @internal
 */
final class CreateCartReminderOptoutsTable extends Migration
{
    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'email_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('email_hash');
        $this->forge->createTable('cart_reminder_optouts');
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable('cart_reminder_optouts', true);
    }
}
