<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use Closure;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\Mock\MockSession;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Authentication\StaffEmail2FA;
use IgniterShop\Users\Libraries\StaffTwoFactorState;
use IgniterShop\Users\Models\UserModel;

/**
 * Staff confirm their login with an e-mailed code; customers don't.
 *
 * Each request starts from the session the previous one left, as a
 * browser would, and with a fresh auth service.
 *
 * @internal
 */
final class StaffTwoFactorTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const string PASSWORD = 'correct-horse-battery-9';

    /**
     * The code replaced in a transaction that must really roll back.
     */
    protected array $testsWithoutTransaction = ['testACodeTakenWhileMailingKeepsTheCurrentOne'];

    /**
     * @var MockEmail&object{sent: int}
     */
    private MockEmail $email;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        // The throttler keeps the cache it was created with; give it this
        // test's mock cache so the login rate limit starts over.
        Services::resetSingle('throttler');

        $this->email = new class (config(Email::class)) extends MockEmail {
            public int $sent = 0;

            public function send($autoClear = true)
            {
                $this->sent++;

                return parent::send($autoClear);
            }
        };
        Services::injectMock('email', $this->email);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Services::resetSingle('auth');
        Services::resetSingle('email');
        Factories::reset('actions');

        parent::tearDown();
    }

    public function testTheCodeIsOnlyForStaff(): void
    {
        $action = new StaffEmail2FA();

        $this->assertTrue($action->appliesTo($this->user('superadmin')));
        $this->assertTrue($action->appliesTo($this->user('admin')));
        $this->assertFalse($action->appliesTo($this->user('customer')));
        $this->assertSame(StaffEmail2FA::class, config('Auth')->actions['login']);
    }

    public function testCustomerLogsInWithoutACode(): void
    {
        $customer = $this->user('customer');

        $result = $this->login($customer);

        $result->assertRedirect();
        $this->assertStringNotContainsString('auth/a/', $result->getRedirectUrl() ?? '');
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertNull($this->code($customer));
    }

    public function testAdminLoginWaitsForTheCode(): void
    {
        $admin = $this->user('admin');

        $result = $this->login($admin);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $this->assertFalse($this->auth()->loggedIn());
        $this->assertTrue($this->auth()->isPending());

        // The admin can't open the admin before entering the code
        $this->withSession($_SESSION)->get('admin')->assertRedirect();
    }

    public function testTheRightCodeLogsTheAdminIn(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);

        $result = $this->postForm('auth/a/verify', ['token' => $this->code($admin)]);

        $result->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertSame((int) $admin->id, (int) $this->auth()->getUser()?->id);
        $this->assertNull($this->code($admin));
    }

    public function testTheRightCodeStartsANewSession(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);

        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $session->didRegenerate = false;

        $this->postForm('auth/a/verify', ['token' => $this->code($admin)])->assertRedirect();

        $this->assertTrue($session->didRegenerate);
        $this->assertTrue($this->auth()->loggedIn());
    }

    public function testAWrongCodeIsRefused(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code = (string) $this->code($admin);

        $result = $this->postForm('auth/a/verify', ['token' => $code === '111111' ? '222222' : '111111']);

        $result->assertOK();
        $result->assertSee(lang('Auth.invalid2FAToken'));
        $this->assertTrue($this->auth()->isPending());
        $this->assertSame($code, $this->code($admin));
    }

    public function testAnExpiredCodeIsRefused(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code = (string) $this->code($admin);

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.email2FALifetime') + 1));

        try {
            $result = $this->postForm('auth/a/verify', ['token' => $code]);
        } finally {
            Time::setTestNow();
        }

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.twoFactor.expired'));
        $this->assertTrue($this->auth()->isPending());
    }

    public function testTooManyWrongCodesDiscardTheCode(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code  = (string) $this->code($admin);
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 1; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        }

        $result = $this->postForm('auth/a/verify', ['token' => $wrong]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.twoFactor.tooManyAttempts'));
        $this->assertNull($this->code($admin));

        // The old code no longer works either
        $this->postForm('auth/a/verify', ['token' => $code])->assertRedirectTo(url_to('auth-action-show'));
        $this->assertFalse($this->auth()->loggedIn());
    }

    public function testOpeningTheCodePageKeepsTheCodeAndItsTries(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code  = (string) $this->code($admin);
        $wrong = $code === '111111' ? '222222' : '111111';

        $this->withSession($_SESSION)->get('auth/a/show')->assertOK();
        $this->assertSame($code, $this->code($admin));

        for ($i = 0; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong]);
        }

        // A minute later, past the per-IP rate limit of the auth routes
        Time::setTestNow(Time::now()->addMinutes(1));

        try {
            $this->withSession($_SESSION)->get('auth/a/show')->assertOK();
            $this->assertNull($this->code($admin));

            $result = $this->postForm('auth/a/verify', ['token' => $wrong]);
        } finally {
            Time::setTestNow();
        }

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.twoFactor.tooManyAttempts'));
        $this->assertTrue($this->auth()->isPending());
        $this->assertFalse($this->auth()->loggedIn());
        $this->assertSame(1, $this->email->sent);
    }

    public function testTheCodeIsMailedOnceAndLogsTheAdminIn(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $code = $this->code($admin);

        $page = $this->withSession($_SESSION)->get('auth/a/show');
        $page->assertOK();
        $page->assertSee(lang('Auth.send'));
        $this->assertSame($code, $this->code($admin));
        $this->assertSame(0, $this->email->sent);

        $this->postForm('auth/a/handle', ['email' => $admin->email])->assertOK();
        $this->assertSame(1, $this->email->sent);

        $this->postForm('auth/a/verify', ['token' => $this->code($admin)])->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
    }

    public function testANewCodeIsMailedOnlyAfterTheCooldown(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code  = (string) $this->code($admin);
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 1; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        }

        // Too soon: the same code stays and nothing is mailed
        $this->postForm('auth/a/handle', ['email' => $admin->email])->assertOK();
        $this->assertSame(1, $this->email->sent);
        $this->assertSame($code, $this->code($admin));

        Time::setTestNow(Time::now()->addSeconds($this->pause()));

        try {
            $this->postForm('auth/a/handle', ['email' => $admin->email])->assertOK();
            $this->assertSame(2, $this->email->sent);
            $this->assertNotSame($code, $this->code($admin));

            // The new code has all its tries
            $wrong = $this->code($admin) === '111111' ? '222222' : '111111';

            for ($i = 1; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
                $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
            }

            $result = $this->postForm('auth/a/verify', ['token' => $this->code($admin)]);
        } finally {
            Time::setTestNow();
        }

        $result->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
    }

    public function testWithoutAMailedCodeTheUserIsAskedToWait(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $wrong = $this->code($admin) === '111111' ? '222222' : '111111';

        for ($i = 0; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong]);
        }

        $result = $this->postForm('auth/a/handle', ['email' => $admin->email]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.twoFactor.wait'));
        $this->assertSame(1, $this->email->sent);
        $this->assertNull($this->code($admin));
    }

    public function testTooManyWrongCodesInAllEndThePendingLogin(): void
    {
        $admin  = $this->user('admin');
        $max    = (int) setting('Auth.email2FAMaxAttempts');
        $budget = (int) setting('Auth.email2FAUserMaxAttempts');
        $this->login($admin);
        $this->withSession($_SESSION)->get('auth/a/show')->assertOK();

        $now    = Time::now();
        $result = null;

        try {
            for ($tries = 0; $tries < $budget;) {
                $now = $now->addSeconds($this->pause());
                Time::setTestNow($now);

                $this->postForm('auth/a/handle', ['email' => $admin->email])->assertOK();
                $wrong = $this->code($admin) === '111111' ? '222222' : '111111';

                for ($i = 0; $i < $max && $tries < $budget; $i++, $tries++) {
                    $result = $this->postForm('auth/a/verify', ['token' => $wrong]);
                }
            }

            $this->assertInstanceOf(TestResponse::class, $result);
            $result->assertRedirectTo(url_to('login'));
            $result->assertSessionHas('error', lang('Users.twoFactor.loginAgain'));
            $this->assertFalse($this->auth()->isPending());
            $this->assertFalse($this->auth()->loggedIn());
            $this->assertNull($this->code($admin));
            $this->assertLogContains('warning', 'Staff 2FA: too many wrong codes for user ' . $admin->id);
            $this->assertSame(1, $this->auditCount($admin, 'user.twoFactorLocked'));
            $this->assertSame(0, $this->auditCount($admin, 'user.logout'));

            // Logging in again does not start the count over
            Time::setTestNow($now->addSeconds($this->pause()));
            $sent = $this->email->sent;
            $this->login($admin);
            $this->postForm('auth/a/handle', ['email' => $admin->email])->assertRedirectTo(url_to('login'));
            $this->assertSame($sent, $this->email->sent);
            $this->assertFalse($this->auth()->isPending());
            $this->assertSame(1, $this->auditCount($admin, 'user.twoFactorLocked'));
        } finally {
            Time::setTestNow();
        }
    }

    public function testARightCodeStartsTheCountInAllOver(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $wrong = $this->code($admin) === '111111' ? '222222' : '111111';

        for ($i = 1; $i < (int) setting('Auth.email2FAMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        }

        $this->assertSame(4, (int) $this->state($admin)['failures']);

        $this->postForm('auth/a/verify', ['token' => $this->code($admin)])->assertRedirect();

        $this->assertTrue($this->auth()->loggedIn());
        $this->assertSame(0, (int) $this->state($admin)['failures']);
        $this->assertSame(0, (int) $this->state($admin)['code_attempts']);
    }

    public function testLoggingInAgainKeepsTheMailedCodeAndItsTries(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code  = (string) $this->code($admin);
        $wrong = $code === '111111' ? '222222' : '111111';

        $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();

        // A new browser session
        $_SESSION = [];
        $this->login($admin)->assertRedirectTo(url_to('auth-action-show'));

        $this->assertSame($code, $this->code($admin));
        $this->assertSame(2, (int) $this->state($admin)['code_attempts']);

        $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
        $this->assertSame(1, $this->email->sent);
    }

    public function testOnlyAMailedCodeIsAccepted(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $code = (string) $this->code($admin);

        $result = $this->postForm('auth/a/verify', ['token' => $code]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $this->assertTrue($this->auth()->isPending());
        $this->assertFalse($this->auth()->loggedIn());
        $this->assertSame(0, $this->email->sent);
    }

    public function testACodeThatCouldNotBeMailedChangesNothing(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code  = (string) $this->code($admin);
        $wrong = $code === '111111' ? '222222' : '111111';
        $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        $mailed = $this->state($admin)['mailed_identity_id'];

        Services::injectMock('email', new class (config(Email::class)) extends MockEmail {
            public function send($autoClear = true)
            {
                return false;
            }
        });
        Time::setTestNow(Time::now()->addSeconds($this->pause()));

        try {
            $result = $this->postForm('auth/a/handle', ['email' => $admin->email]);

            $result->assertRedirectTo(url_to('auth-action-show'));
            $result->assertSessionHas('error', lang('Users.twoFactor.notSent'));
            $this->assertSame(1, (int) $this->state($admin)['code_attempts']);
            $this->assertSame($mailed, $this->state($admin)['mailed_identity_id']);
            $this->assertSame($code, $this->code($admin));
            $this->assertTrue($this->auth()->isPending());

            // The code already mailed still works
            $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();
            $this->assertTrue($this->auth()->loggedIn());
        } finally {
            Time::setTestNow();
        }
    }

    public function testACodeInUseIsNotMailed(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code = (string) $this->code($admin);

        // Every new code would be one another login already has
        $taken = $code === '123456' ? '654321' : '123456';
        $this->otherCode($taken);
        Factories::injectMock('actions', StaffEmail2FA::class, new StaffEmail2FA(static fn (): string => $taken));

        Time::setTestNow(Time::now()->addSeconds($this->pause()));

        try {
            $result = $this->postForm('auth/a/handle', ['email' => $admin->email]);

            $result->assertRedirectTo(url_to('auth-action-show'));
            $result->assertSessionHas('error', lang('Users.twoFactor.notSent'));
            $this->assertSame(1, $this->email->sent);
            $this->assertSame($code, $this->code($admin));

            $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();
            $this->assertTrue($this->auth()->loggedIn());
        } finally {
            Time::setTestNow();
        }
    }

    public function testACodeTakenWhileMailingKeepsTheCurrentOne(): void
    {
        $admin = $this->user('admin');
        $this->login($admin);
        $this->sendCode($admin);
        $code = (string) $this->code($admin);
        $next = $code === '123456' ? '654321' : '123456';

        Factories::injectMock('actions', StaffEmail2FA::class, new StaffEmail2FA(static fn (): string => $next));

        // Another login gets the same code while the mail is on its way
        $test = $this;
        Services::injectMock('email', new class (config(Email::class), static fn () => $test->otherCode($next)) extends MockEmail {
            /**
             * @param Closure(): void $meanwhile
             */
            public function __construct(Email $config, private readonly Closure $meanwhile)
            {
                parent::__construct($config);
            }

            public function send($autoClear = true)
            {
                ($this->meanwhile)();

                return parent::send($autoClear);
            }
        });

        Time::setTestNow(Time::now()->addSeconds($this->pause()));

        try {
            $result = $this->postForm('auth/a/handle', ['email' => $admin->email]);

            $result->assertRedirectTo(url_to('auth-action-show'));
            $result->assertSessionHas('error', lang('Users.twoFactor.notSent'));
            $this->assertSame($code, $this->code($admin));

            $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();
            $this->assertTrue($this->auth()->loggedIn());
        } finally {
            Time::setTestNow();
        }
    }

    public function testTheCodeIsMailedAfterAMagicLink(): void
    {
        $admin = $this->user('admin');
        $this->requestMagicLink($admin);
        $this->assertSame(1, $this->email->sent);

        $link = model(UserIdentityModel::class)->getIdentityByType($admin, Session::ID_TYPE_MAGIC_LINK);
        $this->assertInstanceOf(UserIdentity::class, $link);

        Services::resetSingle('auth');
        $this->withSession($_SESSION)->get('login/verify-magic-link?token=' . $link->secret)->assertRedirectTo(url_to('auth-action-show'));
        $this->assertTrue($this->auth()->isPending());

        $this->sendCode($admin);
        $this->assertSame(2, $this->email->sent);

        $this->postForm('auth/a/verify', ['token' => $this->code($admin)])->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
    }

    public function testLoginLinkRequestsDoNotHoldBackTheCode(): void
    {
        $admin = $this->user('admin');

        for ($i = 0; $i < 3; $i++) {
            $this->requestMagicLink($admin);
        }

        $this->assertSame(1, $this->email->sent);

        $_SESSION = [];
        $this->login($admin);
        $this->sendCode($admin);

        $this->assertSame(2, $this->email->sent);
        $this->postForm('auth/a/verify', ['token' => $this->code($admin)])->assertRedirect();
        $this->assertTrue($this->auth()->loggedIn());
    }

    /**
     * The development one-click login uses loginById(), which starts no
     * login action.
     */
    public function testLoginByIdNeedsNoCode(): void
    {
        $admin = $this->user('superadmin');

        auth()->loginById($admin->id);

        $this->assertTrue(auth()->loggedIn());
        $this->assertNull($this->code($admin));
    }

    /**
     * Seconds past the code mail cooldown and the per-IP rate limit of
     * the auth routes.
     */
    private function pause(): int
    {
        return max((int) setting('Auth.email2FAMailCooldown'), MINUTE) + 1;
    }

    private function requestMagicLink(User $user): void
    {
        $this->postForm('login/magic-link', ['email' => $user->email])->assertOK();
    }

    /**
     * @return array<string, mixed>
     */
    private function state(User $user): array
    {
        return db_connect()->table(StaffTwoFactorState::TABLE)->where('user_id', $user->id)->get()->getRowArray() ?? [];
    }

    private function auditCount(User $user, string $action): int
    {
        return db_connect()->table('audit_logs')->where('user_id', $user->id)->where('action', $action)->countAllResults();
    }

    /**
     * Gives another staff member's pending login the code $code.
     */
    public function otherCode(string $code): void
    {
        $other = $this->user('admin');
        model(UserIdentityModel::class)->insert([
            'user_id' => $other->id,
            'type'    => Session::ID_TYPE_EMAIL_2FA,
            'name'    => 'login',
            'secret'  => $code,
            'expires' => Time::now()->addMinutes(10)->format('Y-m-d H:i:s'),
        ]);
    }

    private function login(User $user): TestResponse
    {
        return $this->postForm('login', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    private function sendCode(User $user): void
    {
        $this->withSession($_SESSION)->get('auth/a/show')->assertOK();
        $this->postForm('auth/a/handle', ['email' => $user->email])->assertOK();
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

    private function code(User $user): ?string
    {
        return model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_EMAIL_2FA)?->secret;
    }

    private function user(string $group): User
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
