<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;

/**
 * @internal
 */
final class PruneInactiveUsersCommandTest extends DatabaseTestCase
{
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
