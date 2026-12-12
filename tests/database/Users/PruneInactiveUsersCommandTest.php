<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Config\Auth;
use IgniterShop\Users\Models\UserModel;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class PruneInactiveUsersCommandTest extends DatabaseTestCase
{
    use OrderFixtures;
    use StreamFilterTrait;

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testDeletesOldAccountsThatWereNeverActivated(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $old       = $this->user(false);
        $activated = $this->user(true);

        Time::setTestNow('2026-01-06 10:00:00');
        $recent = $this->user(false);

        Time::setTestNow('2026-01-10 10:00:00');
        command('users:prune-inactive');

        $this->assertStringContainsString(lang('Users.prune.done', [1, 7]), $this->getStreamFilterBuffer());
        $this->dontSeeInDatabase('users', ['id' => $old->id]);
        $this->dontSeeInDatabase('auth_identities', ['user_id' => $old->id]);
        $this->seeInDatabase('users', ['id' => $activated->id]);
        $this->seeInDatabase('users', ['id' => $recent->id]);

        // The address can register again
        $this->assertNull(model(UserModel::class, false)->findByCredentials(['email' => $old->email]));
    }

    public function testKeepsStaffAndAccountsWithOrders(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $staff = $this->user(false);
        $staff->addGroup('admin');
        $buyer   = $this->user(false);
        $orderId = $this->insertOrderRow((string) $buyer->email);
        db_connect()->table('orders')->where('id', $orderId)->update(['user_id' => $buyer->id]);
        $plain = $this->user(false);

        Time::setTestNow('2026-02-01 10:00:00');
        command('users:prune-inactive');

        $this->assertStringContainsString(lang('Users.prune.done', [1, 7]), $this->getStreamFilterBuffer());
        $this->seeInDatabase('users', ['id' => $staff->id]);
        $this->seeInDatabase('users', ['id' => $buyer->id]);
        $this->dontSeeInDatabase('users', ['id' => $plain->id]);
    }

    public function testEachDeletedAccountIsAudited(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $user = $this->user(false);

        Time::setTestNow('2026-02-01 10:00:00');
        command('users:prune-inactive');

        $this->seeInDatabase('audit_logs', ['action' => 'user.pruned', 'subject_type' => 'user', 'subject_id' => $user->id, 'user_id' => null]);
    }

    public function testDryRunOnlyCounts(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $user = $this->user(false);

        Time::setTestNow('2026-02-01 10:00:00');
        command('users:prune-inactive --dry-run');

        $this->assertStringContainsString(lang('Users.prune.dryRun', [1, 7]), $this->getStreamFilterBuffer());
        $this->seeInDatabase('users', ['id' => $user->id]);
        $this->dontSeeInDatabase('audit_logs', ['action' => 'user.pruned']);
    }

    #[DataProvider('provideZeroOrNullDaysTurnItOff')]
    public function testZeroOrNullDaysTurnItOff(?int $days): void
    {
        $config                      = config(Auth::class);
        $before                      = $config->inactiveAccountDays;
        $config->inactiveAccountDays = $days;

        try {
            Time::setTestNow('2026-01-01 10:00:00');
            $user = $this->user(false);

            Time::setTestNow('2026-06-01 10:00:00');
            command('users:prune-inactive');
        } finally {
            $config->inactiveAccountDays = $before;
        }

        $this->assertStringContainsString(lang('Users.prune.off'), $this->getStreamFilterBuffer());
        $this->seeInDatabase('users', ['id' => $user->id]);
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function provideZeroOrNullDaysTurnItOff(): iterable
    {
        yield 'zero' => [0];

        yield 'null' => [null];
    }

    public function testTheDeleteChecksEachAccountAgain(): void
    {
        $users     = model(UserModel::class, false);
        $activated = $this->user(false);
        $staff     = $this->user(false);
        $plain     = $this->user(false);
        $ids       = [(int) $activated->id, (int) $staff->id, (int) $plain->id];

        // Changed after the accounts were found
        $activated->activate();
        $staff->addGroup('admin');

        $this->assertSame([(int) $plain->id], $users->deleteInactive($ids, 1));
        $this->seeInDatabase('users', ['id' => $activated->id]);
        $this->seeInDatabase('users', ['id' => $staff->id]);
        $this->dontSeeInDatabase('users', ['id' => $plain->id]);
    }

    public function testDeletesTheLoginRecordsOfDeletedAccounts(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $old  = $this->user(false);
        $kept = $this->user(true);

        $logins = db_connect()->table(config(Auth::class)->tables['logins']);
        $now    = Time::now()->toDateTimeString();

        foreach ([[$old, $old->id], [$old, null], [$kept, $kept->id]] as [$user, $userId]) {
            $logins->insert(['ip_address' => '0.0.0.0', 'id_type' => 'email_password', 'identifier' => $user->email, 'user_id' => $userId, 'date' => $now, 'success' => 0]);
        }

        Time::setTestNow('2026-02-01 10:00:00');
        command('users:prune-inactive');

        $this->dontSeeInDatabase('auth_logins', ['identifier' => $old->email]);
        $this->seeInDatabase('auth_logins', ['identifier' => $kept->email]);
    }

    public function testDaysOption(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $user = $this->user(false);

        Time::setTestNow('2026-01-03 10:00:00');
        command('users:prune-inactive --days 1');

        $this->assertStringContainsString(lang('Users.prune.done', [1, 1]), $this->getStreamFilterBuffer());
        $this->dontSeeInDatabase('users', ['id' => $user->id]);
    }

    public function testRefusesInvalidDays(): void
    {
        Time::setTestNow('2026-01-01 10:00:00');
        $user = $this->user(false);

        Time::setTestNow('2026-03-01 10:00:00');
        command('users:prune-inactive --days abc');

        $this->assertStringContainsString(lang('Users.prune.invalidDays'), $this->getStreamFilterBuffer());
        $this->seeInDatabase('users', ['id' => $user->id]);
    }

    private function user(bool $active): User
    {
        $users = model(UserModel::class, false);
        $users->save(new User([
            'email'    => 'pending-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => 'correct-horse-battery-9',
            'active'   => $active,
        ]));

        /** @var User */
        return $users->findById($users->getInsertID());
    }
}
