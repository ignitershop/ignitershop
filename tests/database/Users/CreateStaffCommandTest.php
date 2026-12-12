<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\StreamFilterTrait;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;

/**
 * `staff:create` gives a new shop its first superadmin: a staff account
 * with a printed one-time password that must be changed at the first login.
 *
 * @internal
 */
final class CreateStaffCommandTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    public function testCreatesASuperadminWithAOneTimePassword(): void
    {
        command('staff:create owner@example.com');

        $output = $this->getStreamFilterBuffer();
        $user   = model(UserModel::class)->findByCredentials(['email' => 'owner@example.com']);

        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->inGroup('superadmin'));
        $this->assertTrue($user->active);
        $this->assertTrue($user->requiresPasswordReset());
        $this->assertStringContainsString(lang('Users.staff.cli.created', ['owner@example.com', 'superadmin']), $output);
        $this->assertMatchesRegularExpression('/: ([A-Za-z0-9_-]{24})(?![A-Za-z0-9_-])/', $output);

        preg_match('/: ([A-Za-z0-9_-]{24})(?![A-Za-z0-9_-])/', $output, $match);
        $this->assertTrue(auth()->check(['email' => 'owner@example.com', 'password' => $match[1]])->isOK());

        $this->seeInDatabase('audit_logs', ['action' => 'user.created', 'subject_id' => $user->id]);
        $this->dontSeeInDatabase('queue_jobs', ['queue' => 'emails']);
    }

    public function testCreatesAnAdminWithTheGroupOption(): void
    {
        command('staff:create helper@example.com --group admin');

        $user = model(UserModel::class)->findByCredentials(['email' => 'helper@example.com']);

        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->inGroup('admin'));
        $this->assertFalse($user->inGroup('superadmin'));
    }

    public function testRefusesAnInvalidEmailAnUnknownGroupAndATakenEmail(): void
    {
        command('staff:create not-an-email');
        command('staff:create someone@example.com --group customer');
        command('staff:create owner@example.com');
        command('staff:create owner@example.com');

        $output = $this->getStreamFilterBuffer();

        $this->assertStringContainsString(lang('Users.staff.cli.invalidEmail'), $output);
        $this->assertStringContainsString(lang('Users.staff.errors.group'), $output);
        $this->assertStringContainsString(lang('Users.staff.errors.emailTaken'), $output);
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => 'someone@example.com']));
        $this->seeNumRecords(1, 'auth_identities', ['secret' => 'owner@example.com']);
    }
}
