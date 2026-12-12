<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\RememberModel;
use CodeIgniter\Test\Mock\MockSession;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Users\SessionFixtures;

/**
 * admin/profile: every staff member sees their own account and changes
 * their own password, with the current one.
 *
 * @internal
 */
final class AdminProfileTest extends AdminFeatureTestCase
{
    use SessionFixtures;

    private const string PASSWORD = 'correct-horse-battery-9';

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/profile');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testCustomerIsDenied(): void
    {
        $customer = $this->userInGroup('customer');

        $this->actingAs($customer)->get('admin/profile')->assertRedirect();
        $this->postAs($customer, 'admin/profile/password', ['current_password' => 'x', 'password' => 'y', 'password_confirm' => 'y'])->assertRedirect();
    }

    public function testEveryStaffMemberSeesTheirOwnProfile(): void
    {
        foreach (['admin', 'superadmin'] as $group) {
            $user   = $this->staff($group);
            $result = $this->actingAs($user)->get('admin/profile');

            $result->assertOK();
            $result->assertSee(lang('Users.profile.title'));
            $result->assertSee(esc((string) $user->email));
            $result->assertSee(lang('Users.staff.groups.' . $group));
        }
    }

    public function testTheSidebarLinksToTheProfile(): void
    {
        $result = $this->actingAs($this->staff('admin'))->get('admin');

        $this->assertStringContainsString('href="' . url_to('admin-profile') . '"', (string) $result->response()->getBody());
    }

    public function testShowsTheLatestSignInsOfTheUserOnly(): void
    {
        $user  = $this->staff('admin');
        $other = $this->staff('admin');

        foreach ([[$user, '203.0.113.7'], [$other, '198.51.100.9']] as [$who, $ip]) {
            $this->hasInDatabase('auth_logins', [
                'ip_address' => $ip, 'user_agent' => 'test', 'id_type' => 'email_password',
                'identifier' => (string) $who->email, 'user_id' => $who->id, 'date' => '2026-01-02 10:00:00', 'success' => 1,
            ]);
        }

        $result = $this->actingAs($user)->get('admin/profile');

        $result->assertSee('203.0.113.7');
        $result->assertDontSee('198.51.100.9');
    }

    public function testShowsFailedAttemptsStoredWithoutAUserId(): void
    {
        $user = $this->staff('admin');

        $this->hasInDatabase('auth_logins', [
            'ip_address' => '192.0.2.44', 'user_agent' => 'test', 'id_type' => 'email_password',
            'identifier' => (string) $user->email, 'user_id' => null, 'date' => '2026-01-03 10:00:00', 'success' => 0,
        ]);
        // Somebody else's failed attempt, and a failed attempt of another type
        $this->hasInDatabase('auth_logins', [
            'ip_address' => '192.0.2.45', 'user_agent' => 'test', 'id_type' => 'email_password',
            'identifier' => 'someone@example.com', 'user_id' => null, 'date' => '2026-01-03 10:00:00', 'success' => 0,
        ]);
        $this->hasInDatabase('auth_logins', [
            'ip_address' => '192.0.2.46', 'user_agent' => 'test', 'id_type' => 'magic-link',
            'identifier' => (string) $user->email, 'user_id' => null, 'date' => '2026-01-03 10:00:00', 'success' => 0,
        ]);

        $result = $this->actingAs($user)->get('admin/profile');

        $result->assertSee('192.0.2.44');
        $result->assertSee(lang('Users.profile.loginFailed'));
        $result->assertDontSee('192.0.2.45');
        $result->assertDontSee('192.0.2.46');
    }

    public function testChangingThePasswordEndsOtherSessionsRotatesThisOneAndDropsRememberTokens(): void
    {
        $user  = $this->staff('admin');
        $other = $this->sessionOf($user);
        $mine  = $this->sessionOf($user);
        $token = config('Security')->tokenName;
        $hash  = bin2hex(random_bytes(16));
        model(RememberModel::class)->rememberUser($user, bin2hex(random_bytes(12)), hash('sha256', 'x'), Time::now()->addDays(1)->toDateTimeString());
        $this->seeNumRecords(1, 'auth_remember_tokens', ['user_id' => $user->id]);

        Services::resetSingle('auth');
        Services::resetSingle('security');

        $this->withSession([...$mine, $token => $hash])->post('admin/profile/password', [
            'current_password' => self::PASSWORD,
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
            $token             => $hash,
        ])->assertRedirectTo(url_to('admin-profile'));

        $this->assertTrue($this->loggedInWith($_SESSION));
        $this->assertFalse($this->loggedInWith($other));
        // The session id was regenerated (the test session records it)
        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $this->assertTrue($session->didRegenerate);
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $user->id]);
    }

    public function testChangesThePasswordWithTheCurrentOne(): void
    {
        $user = $this->staff('admin');

        $result = $this->postAs($user, 'admin/profile/password', [
            'current_password' => self::PASSWORD,
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
        ]);

        $result->assertRedirectTo(url_to('admin-profile'));
        $this->assertSame(lang('Users.profile.passwordChanged'), session()->getFlashdata('message'));
        $this->assertTrue($this->passwordWorks($user, 'Novy-Sneh-Kopec-73'));
        $this->assertFalse($this->passwordWorks($user, self::PASSWORD));
        $this->seeInDatabase('audit_logs', ['action' => 'user.passwordChanged', 'subject_id' => $user->id, 'user_id' => $user->id]);
    }

    public function testWrongCurrentPasswordIsRefused(): void
    {
        $user = $this->staff('admin');

        $this->postAs($user, 'admin/profile/password', [
            'current_password' => 'not-my-password',
            'password'         => 'Novy-Sneh-Kopec-73',
            'password_confirm' => 'Novy-Sneh-Kopec-73',
        ])->assertRedirectTo(url_to('admin-profile'));

        $this->assertSame(['current_password' => lang('Users.profile.wrongCurrent')], session()->getFlashdata('errors'));
        $this->assertTrue($this->passwordWorks($user, self::PASSWORD));
        $this->assertNull(session()->getFlashdata('_ci_old_input'));
    }

    public function testWeakMismatchedOrUnchangedPasswordsAreRefused(): void
    {
        $user = $this->staff('admin');

        foreach (['short', 'password123'] as $weak) {
            $this->postAs($user, 'admin/profile/password', ['current_password' => self::PASSWORD, 'password' => $weak, 'password_confirm' => $weak])->assertRedirect();
            $this->assertArrayHasKey('password', session()->getFlashdata('errors'), $weak);
        }

        $this->postAs($user, 'admin/profile/password', ['current_password' => self::PASSWORD, 'password' => 'Novy-Sneh-Kopec-73', 'password_confirm' => 'Iny-Sneh-Kopec-73'])->assertRedirect();
        $this->assertArrayHasKey('password_confirm', session()->getFlashdata('errors'));

        $this->postAs($user, 'admin/profile/password', ['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD])->assertRedirect();
        $this->assertSame(['password' => lang('Users.profile.samePassword')], session()->getFlashdata('errors'));

        $this->assertTrue($this->passwordWorks($user, self::PASSWORD));
    }

    public function testGuessingTheCurrentPasswordIsRateLimited(): void
    {
        $user = $this->staff('admin');

        for ($i = 0; $i < 5; $i++) {
            $this->postAs($user, 'admin/profile/password', ['current_password' => 'wrong'])->assertRedirect();
        }

        $this->postAs($user, 'admin/profile/password', ['current_password' => 'wrong'])->assertStatus(429);
    }

    public function testGuessingFromManyAddressesIsLimitedPerUser(): void
    {
        $user = $this->staff('admin');

        // Ten tries in the last hour, whatever the addresses (the per-user bucket)
        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue(service('throttler')->check('staff-password-user-' . $user->id, 10, HOUR));
        }

        $this->postAs($user, 'admin/profile/password', ['current_password' => self::PASSWORD, 'password' => 'Novy-Sneh-Kopec-73', 'password_confirm' => 'Novy-Sneh-Kopec-73'])->assertStatus(429);
        $this->assertTrue($this->passwordWorks($user, self::PASSWORD));
    }

    private function passwordWorks(User $user, string $password): bool
    {
        return auth('session')->getAuthenticator()->check(['email' => $user->email, 'password' => $password])->isOK();
    }

    private function staff(string $group): User
    {
        $users = model(UserModel::class);
        $users->save(new User([
            'email'    => $group . '-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => self::PASSWORD,
            'active'   => true,
        ]));

        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }
}
