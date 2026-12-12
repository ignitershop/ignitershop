<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\Mock\MockSession;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Authentication\ExpiringEmailActivator;
use IgniterShop\Users\Authentication\Session as AppSession;
use IgniterShop\Users\Authentication\StaffEmail2FA;
use IgniterShop\Users\Models\UserModel;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Opening a login link: customers are logged in (an account not activated
 * yet is activated and asked for a new password), staff wait for their
 * e-mailed code in a new session that lasts to the next request.
 *
 * @internal
 */
final class LoginLinkSessionTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Services::resetSingle('throttler');
        Services::injectMock('email', new MockEmail(config(Email::class)));
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Services::resetSingle('auth');
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testACustomerIsLoggedIn(): void
    {
        $customer = $this->user('customer');

        $result = $this->open($customer);

        $result->assertRedirect();
        $this->assertStringNotContainsString('auth/a/', $result->getRedirectUrl() ?? '');
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertSame((int) $customer->id, (int) $this->auth()->getUser()?->id);
    }

    public function testStaffWaitForTheCodeInANewSession(): void
    {
        $admin   = $this->user('admin');
        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $session->didRegenerate = false;

        $this->open($admin)->assertRedirectTo(url_to('auth-action-show'));

        $this->assertTrue($session->didRegenerate);
        $this->assertTrue($this->auth()->isPending());
        $this->withSession($_SESSION)->get('auth/a/show')->assertOK();
        $this->assertTrue($this->auth()->isPending());
    }

    #[DataProvider('provideAStaleCodeFromAnEarlierLoginIsNotAnOpenAction')]
    public function testAStaleCodeFromAnEarlierLoginIsNotAnOpenAction(?string $expires): void
    {
        $admin = $this->user('admin');
        model(UserIdentityModel::class)->insert([
            'user_id' => $admin->id,
            'type'    => Session::ID_TYPE_EMAIL_2FA,
            'name'    => 'login',
            'secret'  => '123456',
            'expires' => $expires === null ? null : Time::parse($expires)->format('Y-m-d H:i:s'),
        ]);

        $result = $this->open($admin);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionMissing('error');
        $this->assertTrue($this->auth()->isPending());
        $this->assertNotSame('123456', model(UserIdentityModel::class)->getIdentityByType($admin, Session::ID_TYPE_EMAIL_2FA)?->secret);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideAStaleCodeFromAnEarlierLoginIsNotAnOpenAction(): iterable
    {
        yield 'expired' => ['-1 minute'];

        yield 'without expiry' => [null];
    }

    public function testAnOutdatedPendingLoginIsNotTakenOver(): void
    {
        $admin = $this->user('admin');
        $field = setting('Auth.sessionConfig')['field'];

        // A pending login from before the password changed
        $_SESSION[$field] = [
            'id'                        => $admin->id,
            'auth_action'               => StaffEmail2FA::class,
            'auth_action_message'       => 'outdated',
            AppSession::CREDENTIALS_KEY => hash('sha256', 'an old password hash|0'),
        ];

        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $session->didRegenerate = false;

        $this->open($admin)->assertRedirectTo(url_to('auth-action-show'));

        $this->assertTrue($session->didRegenerate);
        $this->assertNotSame('outdated', $_SESSION[$field]['auth_action_message'] ?? null);
        $this->assertNotSame(hash('sha256', 'an old password hash|0'), $_SESSION[$field][AppSession::CREDENTIALS_KEY] ?? null);
        $this->assertTrue($this->auth()->isPending());
    }

    public function testALoginLinkActivatesAnAccountAndAsksForAPassword(): void
    {
        $customer = $this->user('customer', false);
        (new ExpiringEmailActivator())->createIdentity($customer);
        $session = $this->freshSessionFlag();

        $result = $this->open($customer);

        $result->assertRedirect();
        $this->assertStringNotContainsString('auth/a/', $result->getRedirectUrl() ?? '');
        $this->assertTrue($session->didRegenerate);
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertTrue($this->reload($customer)->active);
        $this->assertTrue($this->reload($customer)->requiresPasswordReset());

        $this->withSession($_SESSION)->get('account')->assertRedirectTo(site_url('password/set'));
    }

    public function testAStaffAccountActivatedByALoginLinkStillConfirmsTheCode(): void
    {
        $admin = $this->user('admin', false);
        (new ExpiringEmailActivator())->createIdentity($admin);
        $field = setting('Auth.sessionConfig')['field'];

        // Something left in the browser from an earlier visit
        $_SESSION[$field] = ['auth_action_message' => 'earlier'];
        $session          = $this->freshSessionFlag();

        $this->open($admin)->assertRedirectTo(url_to('auth-action-show'));

        $this->assertTrue($session->didRegenerate);
        $this->assertNotSame('earlier', $_SESSION[$field]['auth_action_message'] ?? null);
        $this->assertTrue($this->auth()->isPending());
        $this->assertTrue($this->reload($admin)->active);
        $this->assertTrue($this->reload($admin)->requiresPasswordReset());

        // The pending login lasts, and the code completes it
        $this->withSession($_SESSION)->get('auth/a/show')->assertOK();
        $this->postForm('auth/a/handle', ['email' => $admin->email])->assertOK();
        $code = model(UserIdentityModel::class)->getIdentityByType($admin, Session::ID_TYPE_EMAIL_2FA)?->secret;
        $this->assertIsString($code);

        $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertSame((int) $admin->id, (int) $this->auth()->getUser()?->id);
    }

    private function open(User $user): TestResponse
    {
        $token = bin2hex(random_bytes(10));
        model(UserIdentityModel::class)->insert([
            'user_id' => $user->id,
            'type'    => Session::ID_TYPE_MAGIC_LINK,
            'secret'  => $token,
            'expires' => Time::now()->addMinutes(10)->format('Y-m-d H:i:s'),
        ]);

        Services::resetSingle('auth');

        return $this->withSession($_SESSION)->get('login/verify-magic-link?token=' . $token);
    }

    private function freshSessionFlag(): MockSession
    {
        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $session->didRegenerate = false;

        return $session;
    }

    private function reload(User $user): User
    {
        $fresh = model(UserModel::class)->findById($user->id);
        $this->assertInstanceOf(User::class, $fresh);

        return $fresh;
    }

    /**
     * Posts a form with the CSRF token it would carry, keeping the session.
     *
     * @param array<string, mixed> $data
     */
    private function postForm(string $uri, array $data): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');

        return $this->withSession([...$_SESSION, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
    }

    private function auth(): Session
    {
        Services::resetSingle('auth');

        /** @var Session */
        return auth('session')->getAuthenticator();
    }

    private function user(string $group, bool $active = true): User
    {
        $users = model(UserModel::class);
        $users->save(new User([
            'email'    => $group . '-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => 'correct-horse-battery-9',
            'active'   => $active,
        ]));

        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }
}
