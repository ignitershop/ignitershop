<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\RememberModel as ShieldRememberModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Models\RememberModel;
use IgniterShop\Users\Models\UserModel;

/**
 * Remember-me is for activated customer accounts only: a remembered
 * device skips the login actions, so for staff it would skip the e-mailed
 * 2FA code, and for a new account its activation.
 *
 * @internal
 */
final class StaffRememberMeTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const string PASSWORD = 'correct-horse-battery-9';

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Services::resetSingle('throttler');
        Services::resetSingle('auth');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Services::resetSingle('auth');
        Services::resetSingle('request');

        parent::tearDown();
    }

    public function testTheSessionAuthenticatorIsTheStaffAwareOne(): void
    {
        $this->assertInstanceOf(Session::class, auth('session')->getAuthenticator());
    }

    public function testStaffAskingToBeRememberedGetNoToken(): void
    {
        foreach (['superadmin', 'admin'] as $group) {
            $staff = $this->user($group);

            $result = $this->login($staff);

            $result->assertRedirectTo(url_to('auth-action-show'));
            $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $staff->id]);
            $this->assertFalse($result->response()->hasCookie($this->cookieName()));

            $_SESSION = [];
        }
    }

    public function testCustomersAreStillRemembered(): void
    {
        $customer = $this->user('customer');

        $result = $this->login($customer);

        $result->assertRedirect();
        $this->seeNumRecords(1, 'auth_remember_tokens', ['user_id' => $customer->id]);
        $this->assertTrue($result->response()->hasCookie($this->cookieName()));
    }

    public function testAnExistingStaffTokenDoesNotLogIn(): void
    {
        $admin = $this->user('admin');
        $token = $this->rememberToken($admin);

        $this->assertFalse($this->authWithCookie($token)->loggedIn());
        // The token is useless, so it is gone
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $admin->id]);
    }

    public function testAnExistingCustomerTokenLogsIn(): void
    {
        $customer = $this->user('customer');
        $token    = $this->rememberToken($customer);

        $auth = $this->authWithCookie($token);

        $this->assertTrue($auth->loggedIn());
        $this->assertSame((int) $customer->id, (int) $auth->getUser()?->id);
    }

    public function testOnlyCustomersMayBeRemembered(): void
    {
        $this->assertFalse(RememberModel::mayRemember($this->user('superadmin')));
        $this->assertFalse(RememberModel::mayRemember($this->user('admin')));
        $this->assertTrue(RememberModel::mayRemember($this->user('customer')));
        $this->assertFalse(RememberModel::mayRemember($this->user('customer', false)));
    }

    public function testAnAccountNotActivatedIsNotRemembered(): void
    {
        $customer = $this->user('customer', false);

        $this->login($customer);
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $customer->id]);

        $token = $this->rememberToken($customer);

        $this->assertFalse($this->authWithCookie($token)->loggedIn());
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $customer->id]);
    }

    private function login(User $user): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');
        // A fresh response, so no cookie of an earlier login is seen
        Services::resetSingle('response');

        return $this->withSession([$tokenName => $hash])->post('login', [
            'email'    => $user->email,
            'password' => self::PASSWORD,
            'remember' => '1',
            $tokenName => $hash,
        ]);
    }

    /**
     * A remember-me token stored as Shield stores it; returns the cookie value.
     */
    private function rememberToken(User $user): string
    {
        $selector  = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(20));

        model(ShieldRememberModel::class)->rememberUser($user, $selector, hash('sha256', $validator), Time::now()->addDays(1)->toDateTimeString());
        $this->seeNumRecords(1, 'auth_remember_tokens', ['user_id' => $user->id]);

        return $selector . ':' . $validator;
    }

    /**
     * A fresh session authenticator on a request carrying the cookie, with
     * no signed-in user in the session.
     */
    private function authWithCookie(string $token): Session
    {
        $request = service('incomingrequest', null, false);
        $request->setGlobal('cookie', [$this->cookieName() => $token]);
        Services::injectMock('request', $request);
        Services::resetSingle('auth');
        $_SESSION = [];

        $authenticator = auth('session')->getAuthenticator();
        $this->assertInstanceOf(Session::class, $authenticator);

        return $authenticator;
    }

    private function cookieName(): string
    {
        return setting('Cookie.prefix') . setting('Auth.sessionConfig')['rememberCookieName'];
    }

    private function user(string $group, bool $active = true): User
    {
        $users = model(UserModel::class);
        $users->save(new User([
            'email'    => $group . '-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => self::PASSWORD,
            'active'   => $active,
        ]));

        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }
}
