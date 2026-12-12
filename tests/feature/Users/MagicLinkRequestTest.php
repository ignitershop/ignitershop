<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;

/**
 * Requesting a login link: the same answer whether the address has an
 * account or not, a pending staff invite survives the request, one
 * address gets a link only so often, and a banned user has no link that
 * works.
 *
 * @internal
 */
final class MagicLinkRequestTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    /**
     * @var MockEmail&object{sent: list<string>}
     */
    private MockEmail $email;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        // A fresh throttler with this test's mock cache (auth-rates on login*)
        Services::resetSingle('throttler');

        $this->email = new class (config(Email::class)) extends MockEmail {
            /**
             * @var list<string>
             */
            public array $sent = [];

            public function send($autoClear = true)
            {
                $this->sent[] = implode(',', (array) $this->recipients);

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

    public function testKnownAndUnknownAddressesGetTheSameAnswer(): void
    {
        $user = $this->user('customer');

        $known   = $this->request((string) $user->email);
        $unknown = $this->request('nobody-' . bin2hex(random_bytes(4)) . '@example.com');

        $message = esc(lang('Users.magicLinkSent', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)]));

        foreach ([$known, $unknown] as $result) {
            $result->assertOK();
            $result->assertSee($message);
            $this->assertNull($result->getRedirectUrl());
        }

        $unknown->assertDontSee('nobody-');
        $this->assertInstanceOf(UserIdentity::class, $this->magicLink($user));
    }

    public function testAnInvalidAddressIsStillRefused(): void
    {
        $result = $this->request('not-an-address');

        $result->assertRedirectTo(url_to('magic-link'));
        $result->assertSessionHas('errors');
    }

    public function testARequestedLinkDoesNotReplaceAPendingInvite(): void
    {
        $staff = $this->user('admin');
        (new StaffInviteMailer())->send((int) $staff->id);
        $invite = $this->magicLink($staff);
        $this->assertInstanceOf(UserIdentity::class, $invite);

        $this->request((string) $staff->email)->assertOK();

        $identities = model(UserIdentityModel::class)->getIdentitiesByTypes($staff, [Session::ID_TYPE_MAGIC_LINK]);
        $this->assertCount(1, $identities);
        $this->assertSame($invite->secret, $identities[0]->secret);
        $this->assertSame(StaffInviteMailer::IDENTITY_NAME, $identities[0]->name);
    }

    public function testAnExpiredInviteIsReplacedByANewLink(): void
    {
        $staff = $this->user('admin');
        (new StaffInviteMailer())->send((int) $staff->id);
        $invite = $this->magicLink($staff);
        $this->assertInstanceOf(UserIdentity::class, $invite);

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.staffInviteLifetime') + 1));

        try {
            $this->request((string) $staff->email)->assertOK();
        } finally {
            Time::setTestNow();
        }

        $link = $this->magicLink($staff);
        $this->assertInstanceOf(UserIdentity::class, $link);
        $this->assertNotSame($invite->secret, $link->secret);
        $this->assertNull($link->name);
    }

    public function testASecondRequestWithinTheCooldownSendsNoMail(): void
    {
        $user    = $this->user('customer');
        $message = esc(lang('Users.magicLinkSent', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)]));

        $this->request((string) $user->email)->assertSee($message);
        $link = $this->magicLink($user);
        $this->assertInstanceOf(UserIdentity::class, $link);

        // Another address is not held back by it
        $other = $this->user('customer');
        $this->request((string) $other->email)->assertSee($message);

        $second = $this->request(strtoupper((string) $user->email));

        $second->assertOK();
        $second->assertSee($message);
        $this->assertSame([(string) $user->email, (string) $other->email], $this->email->sent);
        $this->assertSame($link->secret, $this->magicLink($user)?->secret);

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.authMailCooldown') + 1));

        try {
            $this->request((string) $user->email)->assertSee($message);
        } finally {
            Time::setTestNow();
        }

        $this->assertCount(3, $this->email->sent);
        $this->assertNotSame($link->secret, $this->magicLink($user)?->secret);
    }

    public function testOneAddressGetsADailyMaximum(): void
    {
        $user  = $this->user('customer');
        $limit = (int) setting('Auth.authMailDailyLimit');
        $now   = Time::now();

        try {
            for ($i = 0; $i <= $limit; $i++) {
                Time::setTestNow($now->addSeconds($i * ((int) setting('Auth.authMailCooldown') + 1)));
                $this->request((string) $user->email)->assertOK();
            }
        } finally {
            Time::setTestNow();
        }

        $this->assertCount($limit, $this->email->sent);
    }

    public function testABannedUserGetsNoLink(): void
    {
        $user = $this->user('customer');
        $user->ban();

        $result = $this->request((string) $user->email);

        $result->assertOK();
        $result->assertSee(esc(lang('Users.magicLinkSent', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)])));
        $this->assertSame([], $this->email->sent);
        $this->assertNull($this->magicLink($user));
    }

    public function testALinkSentBeforeTheBanDoesNotLogIn(): void
    {
        $user = $this->user('customer');
        $this->request((string) $user->email);
        $token = (string) $this->magicLink($user)?->secret;
        $user->ban();

        Services::resetSingle('auth');
        $result = $this->withSession([])->get('login/verify-magic-link?token=' . $token);

        $result->assertRedirectTo(url_to('login'));
        $result->assertSessionHas('error', lang('Auth.bannedUser'));
        $this->assertFalse(auth('session')->loggedIn());
        $this->assertNull($this->magicLink($user));
        $this->seeInDatabase('auth_logins', ['id_type' => Session::ID_TYPE_MAGIC_LINK, 'user_id' => $user->id, 'success' => 0]);
    }

    public function testDeactivatingStaffDeletesTheirLinksAndCodes(): void
    {
        $staff = $this->user('admin');
        (new StaffInviteMailer())->send((int) $staff->id);
        $this->assertInstanceOf(UserIdentity::class, $this->magicLink($staff));
        model(UserIdentityModel::class)->insert([
            'user_id' => $staff->id,
            'type'    => Session::ID_TYPE_EMAIL_2FA,
            'name'    => 'login',
            'secret'  => '123456',
            'expires' => Time::now()->addMinutes(10)->format('Y-m-d H:i:s'),
        ]);

        (new StaffService())->deactivate($this->user('superadmin'), $staff);

        $this->assertNull($this->magicLink($staff));
        $this->assertNull(model(UserIdentityModel::class)->getIdentityByType($staff, Session::ID_TYPE_EMAIL_2FA));
        $this->assertTrue($this->reload($staff)->isBanned());
    }

    private function request(string $email): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');

        return $this->withSession([$tokenName => $hash])->post('login/magic-link', ['email' => $email, $tokenName => $hash]);
    }

    private function magicLink(User $user): ?UserIdentity
    {
        return model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_MAGIC_LINK);
    }

    private function reload(User $user): User
    {
        /** @var User */
        return model(UserModel::class)->findById($user->id);
    }

    private function user(string $group): User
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
