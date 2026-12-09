<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Filters\ForcePasswordResetFilter;
use CodeIgniter\Shield\Models\RememberModel;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Locales;
use IgniterShop\Users\Exceptions\StaffException;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;
use Tests\Support\Users\SessionFixtures;

/**
 * Staff management under admin/staff, its guards and the audit entries.
 *
 * @internal
 */
final class AdminStaffTest extends AdminFeatureTestCase
{
    use SessionFixtures;

    public function testGuestIsSentToLogin(): void
    {
        $result = $this->get('admin/staff');

        $result->assertRedirect();
        $this->assertStringContainsString('login', $result->getRedirectUrl() ?? '');
    }

    public function testAdminIsDenied(): void
    {
        $admin = $this->staff('admin');

        $this->actingAs($admin)->get('admin/staff')->assertRedirect();
        $this->postAs($admin, 'admin/staff', ['email' => 'new@example.com', 'group' => 'superadmin'])->assertRedirect();

        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => 'new@example.com']));
    }

    public function testSuperadminSeesTheStaffButNoCustomers(): void
    {
        $superadmin = $this->staff('superadmin');
        $admin      = $this->staff('admin');
        $customer   = $this->staff('customer');

        $result = $this->actingAs($superadmin)->get('admin/staff');

        $result->assertOK();
        $result->assertSee(esc((string) $admin->email));
        $result->assertSee(esc((string) $superadmin->email));
        $result->assertDontSee(esc((string) $customer->email));
    }

    public function testSuperadminInvitesAStaffMember(): void
    {
        $superadmin = $this->staff('superadmin');

        $result = $this->postAs($superadmin, 'admin/staff', ['email' => 'New.Admin@Example.com', 'group' => 'admin']);

        $result->assertRedirectTo(url_to('admin-staff'));
        $user = model(UserModel::class)->findByCredentials(['email' => 'new.admin@example.com']);
        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->inGroup('admin'));
        $this->assertTrue($user->requiresPasswordReset());
        $this->seeInDatabase('queue_jobs', ['queue' => 'emails', 'status' => 0]);
        $this->assertStringContainsString(StaffInviteMailer::JOB, (string) $this->grabFromDatabase('queue_jobs', 'payload', ['queue' => 'emails']));
        $this->seeInDatabase('audit_logs', ['action' => 'user.invited', 'subject_id' => $user->id, 'user_id' => $superadmin->id]);
    }

    public function testInviteRefusesATakenEmailAndAnUnknownGroup(): void
    {
        $superadmin = $this->staff('superadmin');
        $customer   = $this->staff('customer');

        $this->postAs($superadmin, 'admin/staff', ['email' => $customer->email, 'group' => 'admin'])
            ->assertSessionHas('error', lang('Users.staff.errors.emailTaken'));
        $this->assertFalse(model(UserModel::class)->findById($customer->id)?->inGroup('admin'));

        $this->postAs($superadmin, 'admin/staff', ['email' => 'x@example.com', 'group' => 'customer'])->assertRedirectTo(url_to('admin-staff-new'));
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => 'x@example.com']));
    }

    public function testTheInviteMailCarriesAOneTimeLoginLink(): void
    {
        $user = $this->staff('admin');

        (new StaffInviteMailer())->send((int) $user->id, ['locale' => Locales::second()]);

        $identity = model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_MAGIC_LINK);
        $this->assertInstanceOf(UserIdentity::class, $identity);
        $this->assertTrue($identity->expires->isAfter('+2 days'));
        $this->assertStringContainsString('token=' . $identity->secret, (new StaffInviteMailer())->render($user, (string) $identity->secret));
    }

    public function testSuperadminChangesTheGroupOfAnotherMember(): void
    {
        $superadmin = $this->staff('superadmin');
        $admin      = $this->staff('admin');

        // The role change asks first, in the primary tone: nothing is destroyed
        $list = $this->actingAs($superadmin)->get('admin/staff');
        $this->assertStringContainsString('hx-confirm="' . esc(lang('Users.staff.changeGroupConfirm'), 'attr') . '" data-confirm-tone="primary" data-confirm-label="' . esc(lang('Users.staff.changeGroup'), 'attr') . '"', (string) $list->response()->getBody());

        $this->postAs($superadmin, 'admin/staff/' . $admin->id . '/group', ['group' => 'superadmin'])
            ->assertSessionHas('message', lang('Users.staff.groupChanged'));

        $admin = model(UserModel::class)->findById($admin->id);
        $this->assertTrue($admin?->inGroup('superadmin'));
        $this->assertFalse($admin->inGroup('admin'));
        $this->seeInDatabase('audit_logs', ['action' => 'user.group', 'subject_id' => $admin->id]);
    }

    public function testNobodyChangesOrDeactivatesThemselves(): void
    {
        $superadmin = $this->staff('superadmin');
        $this->staff('superadmin');

        $this->postAs($superadmin, 'admin/staff/' . $superadmin->id . '/group', ['group' => 'admin'])
            ->assertSessionHas('error', lang('Users.staff.errors.self'));
        $this->postAs($superadmin, 'admin/staff/' . $superadmin->id . '/deactivate')
            ->assertSessionHas('error', lang('Users.staff.errors.self'));

        $user = model(UserModel::class)->findById($superadmin->id);
        $this->assertTrue($user?->inGroup('superadmin'));
        $this->assertFalse($user->isBanned());
    }

    public function testTheLastActiveSuperadminStays(): void
    {
        $actor      = $this->staff('admin');
        $superadmin = $this->staff('superadmin');
        $service    = new StaffService();

        foreach ([
            static fn () => $service->deactivate($actor, $superadmin),
            static fn () => $service->changeGroup($actor, $superadmin, 'admin'),
        ] as $change) {
            try {
                $change();
                $this->fail('The last superadmin was changed.');
            } catch (StaffException $e) {
                $this->assertSame(lang('Users.staff.errors.lastSuperadmin'), $e->getMessage());
            }
        }

        // A deactivated superadmin doesn't count
        $other = $this->staff('superadmin');
        $other->ban();

        $this->expectException(StaffException::class);
        $service->deactivate($actor, $superadmin);
    }

    public function testDeactivateAndReactivate(): void
    {
        $superadmin = $this->staff('superadmin');
        $admin      = $this->staff('admin');

        $this->postAs($superadmin, 'admin/staff/' . $admin->id . '/deactivate')->assertSessionHas('message', lang('Users.staff.deactivated'));
        $this->assertTrue(model(UserModel::class)->findById($admin->id)?->isBanned());
        $this->seeInDatabase('audit_logs', ['action' => 'user.deactivated', 'subject_id' => $admin->id]);

        // A deactivated member can't log in
        auth()->logout();
        $this->assertFalse(auth()->attempt(['email' => $admin->email, 'password' => 'correct-horse-battery-9'])->isOK());

        $this->postAs($superadmin, 'admin/staff/' . $admin->id . '/activate')->assertSessionHas('message', lang('Users.staff.activated'));
        $reloaded = model(UserModel::class)->findById($admin->id);
        $this->assertInstanceOf(User::class, $reloaded);
        $this->assertFalse($reloaded->isBanned());
        $this->seeInDatabase('audit_logs', ['action' => 'user.activated', 'subject_id' => $admin->id]);
    }

    public function testCustomersAreNotManagedHere(): void
    {
        $customer = $this->staff('customer');

        $this->expectException(PageNotFoundException::class);
        $this->postAs($this->staff('superadmin'), 'admin/staff/' . $customer->id . '/deactivate');
    }

    public function testForcedResetLeadsToThePasswordPage(): void
    {
        $superadmin = $this->staff('superadmin');
        $admin      = $this->staff('admin');

        $this->postAs($superadmin, 'admin/staff/' . $admin->id . '/force-reset')->assertSessionHas('message', lang('Users.staff.resetForced'));
        $this->seeInDatabase('audit_logs', ['action' => 'user.passwordResetForced', 'subject_id' => $admin->id]);

        auth()->logout();
        auth()->login(model(UserModel::class)->findById($admin->id));
        $redirect = (new ForcePasswordResetFilter())->before(service('request'));

        $this->assertSame(url_to('password-set'), $redirect?->getHeaderLine('Location'));
    }

    public function testThePasswordPageSetsANewPassword(): void
    {
        config('Auth')->passwordValidators = array_values(array_filter(
            config('Auth')->passwordValidators,
            static fn (string $validator): bool => ! str_contains($validator, 'Pwned'),
        ));

        $admin = $this->staff('admin');
        $admin->forcePasswordReset();

        $this->actingAs($admin)->get('password/set')->assertOK();

        $this->postAs($admin, 'password/set', ['password' => 'a-new-long-passphrase-7', 'password_confirm' => 'something-else-7'])
            ->assertRedirectTo(url_to('password-set'));
        $this->assertTrue($admin->requiresPasswordReset());

        $this->postAs($admin, 'password/set', ['password' => 'a-new-long-passphrase-7', 'password_confirm' => 'a-new-long-passphrase-7'])
            ->assertRedirectTo(url_to('admin-dashboard'));
        $this->assertFalse($admin->requiresPasswordReset());

        auth()->logout();
        $this->assertTrue(auth()->check(['email' => $admin->email, 'password' => 'a-new-long-passphrase-7'])->isOK());
    }

    public function testTheNewPasswordEndsTheOtherSessionsButKeepsThisOne(): void
    {
        config('Auth')->passwordValidators = array_values(array_filter(
            config('Auth')->passwordValidators,
            static fn (string $validator): bool => ! str_contains($validator, 'Pwned'),
        ));

        $admin = $this->staff('admin');
        (new StaffService())->forcePasswordReset($admin);
        $other = $this->sessionOf($admin);
        $mine  = $this->sessionOf($admin);
        $token = config('Security')->tokenName;
        $hash  = bin2hex(random_bytes(16));

        // The request reads who is logged in from the session it carries
        Services::resetSingle('auth');
        Services::resetSingle('security');

        $this->withSession([...$mine, $token => $hash])->post('password/set', [
            'password'         => 'a-new-long-passphrase-7',
            'password_confirm' => 'a-new-long-passphrase-7',
            $token             => $hash,
        ])->assertRedirectTo(url_to('admin-dashboard'));

        $this->assertTrue($this->loggedInWith($_SESSION));
        $this->assertFalse($this->loggedInWith($other));
    }

    public function testANewPasswordForgetsRememberedDevices(): void
    {
        config('Auth')->passwordValidators = array_values(array_filter(
            config('Auth')->passwordValidators,
            static fn (string $validator): bool => ! str_contains($validator, 'Pwned'),
        ));

        // Only customers may be remembered (IgniterShop\Users\Models\RememberModel)
        $customer = $this->staff('customer');
        $customer->forcePasswordReset();
        model(RememberModel::class)->rememberUser($customer, bin2hex(random_bytes(12)), hash('sha256', 'validator'), Time::now()->addDays(1)->toDateTimeString());
        $this->seeNumRecords(1, 'auth_remember_tokens', ['user_id' => $customer->id]);

        $this->postAs($customer, 'password/set', ['password' => 'a-new-long-passphrase-7', 'password_confirm' => 'a-new-long-passphrase-7'])
            ->assertRedirect();

        $this->assertFalse($customer->requiresPasswordReset());
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $customer->id]);
    }

    public function testThePasswordPageNeedsAForcedReset(): void
    {
        $admin = $this->staff('admin');

        $this->actingAs($admin)->get('password/set')->assertRedirectTo(url_to('admin-dashboard'));
        $this->postAs($admin, 'password/set', ['password' => 'a-new-long-passphrase-7', 'password_confirm' => 'a-new-long-passphrase-7'])
            ->assertRedirectTo(url_to('admin-dashboard'));
        $this->assertFalse(auth()->check(['email' => $admin->email, 'password' => 'a-new-long-passphrase-7'])->isOK());
    }

    private function staff(string $group): User
    {
        $users = model(UserModel::class);
        $users->save(new User([
            'email'    => $group . '-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => 'correct-horse-battery-9',
            'active'   => true,
        ]));

        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }
}
