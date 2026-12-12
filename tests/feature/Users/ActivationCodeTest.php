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
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Authentication\ExpiringEmailActivator;
use IgniterShop\Users\Libraries\ActivationAttempts;
use IgniterShop\Users\Models\UserModel;

/**
 * A new account is activated with an e-mailed code that expires, allows
 * a few wrong tries, and is mailed to one address only so often.
 *
 * The user is pending the way Shield leaves them after registering or
 * after logging in again before activating: an inactive user with an
 * activation code. Each request starts from the session the previous one
 * left, with a fresh auth service.
 *
 * @internal
 */
final class ActivationCodeTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    private const string PASSWORD = 'correct-horse-battery-9';

    /**
     * @var MockEmail&object{sent: int}
     */
    private MockEmail $email;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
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

        parent::tearDown();
    }

    public function testRegistrationUsesTheExpiringActivator(): void
    {
        $this->assertSame(ExpiringEmailActivator::class, config('Auth')->actions['register']);
    }

    public function testTheRightCodeActivatesTheAccount(): void
    {
        $user = $this->pendingUser();
        $this->show()->assertOK();
        $this->assertSame(1, $this->email->sent);

        $result = $this->postForm('auth/a/verify', ['token' => $this->code($user)]);

        $result->assertRedirect();
        $this->assertTrue($this->reload($user)->active);
        $this->assertNull($this->code($user));
    }

    public function testAnExpiredCodeIsRefused(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $code = (string) $this->code($user);

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.emailActivateLifetime') + 1));

        try {
            $result = $this->postForm('auth/a/verify', ['token' => $code]);
        } finally {
            Time::setTestNow();
        }

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.activation.expired'));
        $this->assertFalse($this->reload($user)->active);
    }

    public function testTooManyWrongCodesDiscardTheCode(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $code  = (string) $this->code($user);
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 1; $i < (int) setting('Auth.emailActivateMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong])->assertOK();
        }

        $result = $this->postForm('auth/a/verify', ['token' => $wrong]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.activation.tooManyAttempts'));
        $this->assertNull($this->code($user));

        // The old code no longer works either
        $this->postForm('auth/a/verify', ['token' => $code])->assertRedirectTo(url_to('auth-action-show'));
        $this->assertFalse($this->reload($user)->active);
    }

    public function testTheTriesAreKeptInTheDatabase(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $code  = (string) $this->code($user);
        $wrong = $code === '111111' ? '222222' : '111111';
        $max   = (int) setting('Auth.emailActivateMaxAttempts');

        for ($i = 1; $i < $max; $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong]);
        }

        $this->seeInDatabase(ActivationAttempts::TABLE, ['user_id' => $user->id, 'attempts' => $max - 1]);

        // A cleared cache gives no new tries
        cache()->clean();
        $this->postForm('auth/a/verify', ['token' => $wrong])->assertRedirectTo(url_to('auth-action-show'));

        $this->assertNull($this->code($user));
        $this->assertFalse($this->reload($user)->active);
    }

    public function testATryIsTakenBeforeTheCodeIsChecked(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $code = (string) $this->code($user);
        $max  = (int) setting('Auth.emailActivateMaxAttempts');

        // Another request took the last try a moment ago
        db_connect()->table(ActivationAttempts::TABLE)->ignore(true)->insert(['user_id' => $user->id, 'attempts' => $max]);

        $result = $this->postForm('auth/a/verify', ['token' => $code]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.activation.tooManyAttempts'));
        $this->assertFalse($this->reload($user)->active);
    }

    public function testTheLastTryMayBeTheRightCode(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $code = (string) $this->code($user);
        $max  = (int) setting('Auth.emailActivateMaxAttempts');

        db_connect()->table(ActivationAttempts::TABLE)->ignore(true)->insert(['user_id' => $user->id, 'attempts' => $max - 1]);

        $this->postForm('auth/a/verify', ['token' => $code])->assertRedirect();

        $this->assertTrue($this->reload($user)->active);
        $this->dontSeeInDatabase(ActivationAttempts::TABLE, ['user_id' => $user->id]);
    }

    /**
     * Shield creates a code without mailing it when an inactive user logs
     * in again. That code gives no new tries; only a mailed one does.
     */
    public function testAnUnsentCodeGivesNoNewTries(): void
    {
        $user = $this->pendingUser();
        $this->show();
        $wrong = $this->code($user) === '111111' ? '222222' : '111111';

        for ($i = 0; $i < (int) setting('Auth.emailActivateMaxAttempts'); $i++) {
            $this->postForm('auth/a/verify', ['token' => $wrong]);
        }

        $code = (new ExpiringEmailActivator())->createIdentity($user);

        $result = $this->postForm('auth/a/verify', ['token' => $code]);

        $result->assertRedirectTo(url_to('auth-action-show'));
        $result->assertSessionHas('error', lang('Users.activation.tooManyAttempts'));
        $this->assertFalse($this->reload($user)->active);
    }

    public function testANewCodeIsMailedOnlyAfterTheCooldown(): void
    {
        $user = $this->pendingUser();
        $this->show()->assertOK();
        $code = $this->code($user);

        $again = $this->show();

        $again->assertOK();
        $again->assertSee(esc(lang('Auth.emailActivateBody')));
        $this->assertSame(1, $this->email->sent);
        $this->assertSame($code, $this->code($user));

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.activationMailCooldown') + 1));

        try {
            $this->show()->assertOK();
        } finally {
            Time::setTestNow();
        }

        $this->assertSame(2, $this->email->sent);
        $this->assertNotSame($code, $this->code($user));
    }

    /**
     * An inactive user with an activation code, logged in with the
     * password: Shield's pending state after registering.
     */
    private function pendingUser(): User
    {
        $users = model(UserModel::class);
        $users->save(new User([
            'email'    => 'new-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => self::PASSWORD,
            'active'   => false,
        ]));

        $user = $this->reload((int) $users->getInsertID());
        $user->addGroup('customer');
        (new ExpiringEmailActivator())->createIdentity($user);

        $this->postForm('login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertTrue($this->auth()->isPending());

        return $user;
    }

    private function show(): TestResponse
    {
        Services::resetSingle('auth');

        return $this->withSession($_SESSION)->get('auth/a/show');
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
        return model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_EMAIL_ACTIVATE)?->secret;
    }

    private function reload(int|string|User $user): User
    {
        /** @var User */
        return model(UserModel::class)->findById($user instanceof User ? $user->id : $user);
    }
}
