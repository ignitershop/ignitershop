<?php

declare(strict_types=1);

namespace IgniterShop\Users\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;
use CodeIgniter\Database\Migration;
use IgniterShop\Users\Libraries\ActivationAttempts;
use Override;

/**
 * One row per user with tries on their account activation code
 * (IgniterShop\Users\Libraries\ActivationAttempts).
 *
 * @internal
 */
final class CreateActivationAttemptsTable extends Migration
{
    /**
     * In Shield's database group, next to the users table.
     *
     * @param Forge<BaseConnection<object|resource, object|resource>>|null $forge
     */
    public function __construct(?Forge $forge = null)
    {
        $group = config('Auth')->DBGroup;

        if ($group !== null) {
            $this->DBGroup = $group;
        }

        parent::__construct($forge);
    }

    #[Override]
    public function up(): void
    {
        $this->forge->addField([
            'user_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'attempts' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addPrimaryKey('user_id');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable(ActivationAttempts::TABLE);
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable(ActivationAttempts::TABLE, true);
    }
}
