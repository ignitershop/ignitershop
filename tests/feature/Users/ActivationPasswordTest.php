<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Authentication\Passwords\PwnedValidator;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;

/**
 * The password chosen at registration is kept only when the account is
 * activated in the session that registered it. An account activated
 * elsewhere (after a login link) needs a new password first.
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

    public function testActivatingAfterALoginLinkRequiresANewPassword(): void
    {
        $this->insertOrderRow(self::EMAIL);

        $registering = [];
        $this->register($registering);
        $user = $this->user();

        // Later, past the mail cooldown, another browser opens a login link
        // for the address: that proves the address and activates the account
        cache()->clean();
        $linked = [];
        $this->postIn($linked, 'login/magic-link', ['email' => self::EMAIL]);
        $this->getIn($linked, 'login/verify-magic-link?token=' . $this->loginToken($user))->assertRedirect();

        $this->assertTrue($this->user()->active);
        $this->assertTrue($this->user()->requiresPasswordReset());
        $this->assertSame('', $this->code($user));
        $this->assertFalse(service('passwords')->verify(self::PASSWORD, (string) $this->user()->getEmailIdentity()?->secret2));

        // The registration password no longer opens the account
        $third = [];
        $this->postIn($third, 'login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->assertFalse($this->loggedIn($third));
        $this->assertFalse($this->loggedIn($registering));

        // The browser that activated the account sets a new password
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
