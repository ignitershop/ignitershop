<?php

declare(strict_types=1);

namespace IgniterShop\Users\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Forge;
use CodeIgniter\Database\Migration;
use IgniterShop\Users\Libraries\StaffTwoFactorState;
use Override;

/**
 * One row per staff member for the e-mailed login code
 * (IgniterShop\Users\Libraries\StaffTwoFactorState): which code was last
 * mailed, the tries on it, the wrong codes in all and the mails sent.
 *
 * @internal
 */
final class CreateStaffTwoFactorTable extends Migration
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
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'mailed_identity_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'code_attempts'      => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'failures'           => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
            'last_failure_at'    => ['type' => 'DATETIME', 'null' => true],
            'mail_sent_at'       => ['type' => 'DATETIME', 'null' => true],
            'mail_day'           => ['type' => 'DATE', 'null' => true],
            'mail_count'         => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addPrimaryKey('user_id');
        $this->forge->addForeignKey('user_id', config('Auth')->tables['users'], 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable(StaffTwoFactorState::TABLE);
    }

    #[Override]
    public function down(): void
    {
        $this->forge->dropTable(StaffTwoFactorState::TABLE, true);
    }
}
