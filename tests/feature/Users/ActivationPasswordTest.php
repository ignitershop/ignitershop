<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Authentication\Passwords\PwnedValidator;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\RememberModel as ShieldRememberModel;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\Mock\MockSession;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;

/**
 * Activating a new account: with the code in the session that registered,
 * the password stays; with a login link, the account is activated and the
 * user sets a password before going on.
 *
 * Each browser is a separate session array; every request starts from the
 * session that browser's previous request left, with fresh services.
 *
 * @internal
 */
final class ActivationPasswordTest extends DatabaseTestCase
{
    use FeatureTestTrait;
    use OrderFixtures;

    private const string EMAIL    = 'owner@example.test';
    private const string PASSWORD = 'Registered-Pass-2026';

    /**
     * @var list<string>
     */
    private array $validators = [];

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Services::resetSingle('throttler');
        Services::injectMock('email', new MockEmail(config(Email::class)));

        // Shield's password rules without the network lookup
        $this->validators                  = config('Auth')->passwordValidators;
        config('Auth')->passwordValidators = array_values(array_filter(
            $this->validators,
            static fn (string $validator): bool => $validator !== PwnedValidator::class,
        ));
    }

    protected function tearDown(): void
    {
        config('Auth')->passwordValidators = $this->validators;
        $_SESSION                          = [];
        Services::resetSingle('auth');
        Services::resetSingle('email');
        Services::resetSingle('passwords');
        Services::resetSingle('request');

        parent::tearDown();
    }

    public function testActivatingInTheRegisteringSessionKeepsThePassword(): void
    {
        $browser = [];
        $this->register($browser);
        $user = $this->user();

        $result = $this->postIn($browser, 'auth/a/verify', ['token' => $this->code($user)]);

        $result->assertRedirect();
        $this->assertTrue($this->user()->active);
        $this->assertFalse($this->user()->requiresPasswordReset());
        $this->assertTrue($this->loggedIn($browser));

        $other = [];
        $this->postIn($other, 'login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->assertTrue($this->loggedIn($other));
    }

    public function testALoginLinkActivatesTheAccountAndAsksForAPassword(): void
    {
        $this->insertOrderRow(self::EMAIL);

        $registering = [];
        $this->register($registering);

        $linked = $this->openLoginLink();

        $this->assertActivatedWithNewPassword($registering, $linked);
    }

    public function testALoginLinkActivatesTheAccountAfterTheCodeIsUsedUp(): void
    {
        $this->insertOrderRow(self::EMAIL);

        $registering = [];
        $this->register($registering);
        $code  = $this->code($this->user());
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 0; $i < (int) setting('Auth.emailActivateMaxAttempts'); $i++) {
            $this->postIn($registering, 'auth/a/verify', ['token' => $wrong]);
        }

        $this->assertSame('', $this->code($this->user()));

        // Some time later, when the request limits for this client are over
        cache()->clean();
        $linked = $this->openLoginLink();

        $this->assertActivatedWithNewPassword($registering, $linked);
    }

    public function testALoginLinkStartsAFreshLoginInTheSameBrowser(): void
    {
        $browser = [];
        $this->register($browser);
        $field = setting('Auth.sessionConfig')['field'];
        $this->assertArrayHasKey('auth_action', $browser[$field]);

        $this->postIn($browser, 'login/magic-link', ['email' => self::EMAIL]);
        $this->getIn($browser, 'login/verify-magic-link?token=' . $this->loginToken($this->user()))->assertRedirect();

        $session = session();
        $this->assertInstanceOf(MockSession::class, $session);
        $this->assertTrue($session->didRegenerate);
        $this->assertArrayNotHasKey('auth_action', $browser[$field] ?? []);
        $this->assertTrue($this->loggedIn($browser));
        $this->assertTrue($this->user()->requiresPasswordReset());
    }

    public function testARememberMeTokenDoesNotOutliveTheActivation(): void
    {
        $registering = [];
        $this->register($registering);
        $user = $this->user();

        // No token for an account not yet activated
        $other = [];
        $this->postIn($other, 'login', ['email' => self::EMAIL, 'password' => self::PASSWORD, 'remember' => '1']);
        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $user->id]);

        // One stored before (an older install) is deleted by the activation
        $selector  = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(20));
        model(ShieldRememberModel::class)->rememberUser($user, $selector, hash('sha256', $validator), Time::now()->addDays(1)->toDateTimeString());

        $this->openLoginLink();

        $this->seeNumRecords(0, 'auth_remember_tokens', ['user_id' => $user->id]);
        $this->assertFalse($this->loggedInWithCookie($selector . ':' . $validator));
    }

    /**
     * Requests a login link for the address in a new browser and opens it.
     *
     * @return array<array-key, mixed> The browser's session
     */
    private function openLoginLink(): array
    {
        $linked = [];
        $this->postIn($linked, 'login/magic-link', ['email' => self::EMAIL]);
        $token = $this->loginToken($this->user());
        $this->assertNotSame('', $token);

        $this->getIn($linked, 'login/verify-magic-link?token=' . $token)->assertRedirect();

        return $linked;
    }

    /**
     * @param array<array-key, mixed> $registering
     * @param array<array-key, mixed> $linked
     */
    private function assertActivatedWithNewPassword(array $registering, array $linked): void
    {
        $user = $this->user();

        $this->assertTrue($user->active);
        $this->assertTrue($user->requiresPasswordReset());
        $this->assertSame('', $this->code($user));
        $this->assertFalse(service('passwords')->verify(self::PASSWORD, (string) $user->getEmailIdentity()?->secret2));

        // The earlier password no longer opens the account
        $third = [];
        $this->postIn($third, 'login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertSessionHas('error', lang('Auth.badAttempt'));
        $this->assertFalse($this->loggedIn($third));
        $this->assertFalse($this->loggedIn($registering));

        // The browser with the link sets a password
        $this->getIn($linked, 'account')->assertRedirectTo(site_url('password/set'));
        $this->postIn($linked, 'password/set', ['password' => 'Lantern-Quietly-Drifts-58', 'password_confirm' => 'Lantern-Quietly-Drifts-58'])
            ->assertRedirect();
        $this->assertFalse($this->user()->requiresPasswordReset());

        $fresh = [];
        $this->postIn($fresh, 'login', ['email' => self::EMAIL, 'password' => 'Lantern-Quietly-Drifts-58']);
        $this->assertTrue($this->loggedIn($fresh));

        $customer = model(CustomerModel::class, false)->where('email', self::EMAIL)->first();
        $this->assertNotNull($customer);
        $this->assertSame((int) $user->id, (int) $customer->user_id);
    }

    /**
     * Whether a new browser with only this remember-me cookie is logged in.
     */
    private function loggedInWithCookie(string $cookie): bool
    {
        $request = service('incomingrequest', null, false);
        $request->setGlobal('cookie', [setting('Cookie.prefix') . setting('Auth.sessionConfig')['rememberCookieName'] => $cookie]);
        Services::injectMock('request', $request);

        return $this->loggedIn([]);
    }

    /**
     * @param array<array-key, mixed> $session
     */
    private function register(array &$session): void
    {
        $this->postIn($session, 'register', [
            'email'            => self::EMAIL,
            'username'         => 'owner' . bin2hex(random_bytes(3)),
            'password'         => self::PASSWORD,
            'password_confirm' => self::PASSWORD,
        ])->assertRedirectTo(site_url('auth/a/show'));
        $this->getIn($session, 'auth/a/show')->assertOK();
    }

    /**
     * @param array<array-key, mixed> $session
     */
    private function getIn(array &$session, string $uri): TestResponse
    {
        Services::resetSingle('auth');

        $result  = $this->withSession($session)->get($uri);
        $session = $_SESSION;

        return $result;
    }

    /**
     * Posts a form with the CSRF token it would carry.
     *
     * @param array<array-key, mixed> $session
     * @param array<string, mixed>    $data
     */
    private function postIn(array &$session, string $uri, array $data): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');
        Services::resetSingle('throttler');

        $result  = $this->withSession([...$session, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
        $session = $_SESSION;

        return $result;
    }

    /**
     * @param array<array-key, mixed> $session
     */
    private function loggedIn(array $session): bool
    {
        $_SESSION = $session;
        Services::resetSingle('auth');

        return auth('session')->loggedIn();
    }

    private function user(): User
    {
        $user = model(UserModel::class, false)->findByCredentials(['email' => self::EMAIL]);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    private function code(User $user): string
    {
        return (string) model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_EMAIL_ACTIVATE)?->secret;
    }

    private function loginToken(User $user): string
    {
        return (string) model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_MAGIC_LINK)?->secret;
    }
}
