<?php

declare(strict_types=1);

namespace Tests\Database\Users;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\PasswordService;
use IgniterShop\Users\Services\StaffService;
use Tests\Support\Users\SessionFixtures;

/**
 * A new password or a forced reset ends the user's other sessions; the
 * session that set the password stays logged in.
 *
 * @internal
 */
final class SessionCredentialsTest extends DatabaseTestCase
{
    use SessionFixtures;

    /**
     * @var array<string, mixed>
     */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->savedSession = $_SESSION ?? [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;

        parent::tearDown();
    }

    public function testBothSessionsStayLoggedInWhileNothingChanges(): void
    {
        $user  = $this->user('customer@example.com', 'customer');
        $one   = $this->sessionOf($user);
        $other = $this->sessionOf($user);

        $this->assertTrue($this->loggedInWith($one));
        $this->assertTrue($this->loggedInWith($other));
    }

    public function testANewPasswordEndsTheOtherSessionsButKeepsThisOne(): void
    {
        $user     = $this->user('customer@example.com', 'customer');
        $other    = $this->sessionOf($user);
        $_SESSION = $this->sessionOf($user);

        $authenticator = $this->sessionAuthenticator();
        $this->assertTrue($authenticator->loggedIn());
        $user->fill(['password' => 'Novy-Sneh-Kopec-73']);
        model(UserModel::class, false)->save($user);
        $authenticator->keepSession($user);
        $mine = $_SESSION;

        $this->assertFalse($this->loggedInWith($other));
        $this->assertTrue($this->loggedInWith($mine));
    }

    public function testAForcedResetEndsEverySessionOfTheStaffMember(): void
    {
        $admin = $this->user('admin@example.com', 'admin');
        $one   = $this->sessionOf($admin);
        $other = $this->sessionOf($admin);

        (new StaffService())->forcePasswordReset($admin);

        $this->assertFalse($this->loggedInWith($one));
        $this->assertFalse($this->loggedInWith($other));
    }

    public function testAfterAForcedResetOnlyTheSessionSettingThePasswordStays(): void
    {
        $admin = $this->user('admin@example.com', 'admin');
        $admin->forcePasswordReset();
        $other    = $this->sessionOf($admin);
        $_SESSION = $this->sessionOf($admin);

        $authenticator = $this->sessionAuthenticator();
        $this->assertTrue($authenticator->loggedIn());
        (new PasswordService())->set($admin, 'Novy-Sneh-Kopec-73');
        $authenticator->keepSession($admin);
        $mine = $_SESSION;

        $this->assertFalse($this->loggedInWith($other));
        $this->assertTrue($this->loggedInWith($mine));
    }

    public function testASessionWithoutTheFingerprintIsLoggedOut(): void
    {
        $user = $this->user('customer@example.com', 'customer');

        $this->assertFalse($this->loggedInWith([setting('Auth.sessionConfig')['field'] => ['id' => $user->id]]));
        $this->assertArrayNotHasKey(setting('Auth.sessionConfig')['field'], $_SESSION);
    }

    public function testKeepingTheSessionOfAnotherUserDoesNothing(): void
    {
        $user     = $this->user('customer@example.com', 'customer');
        $stranger = $this->user('stranger@example.com', 'customer');
        $_SESSION = $this->sessionOf($user);

        $stranger->fill(['password' => 'Novy-Sneh-Kopec-73']);
        model(UserModel::class, false)->save($stranger);
        $this->sessionAuthenticator()->keepSession($stranger);

        $this->assertSame($user->id, $_SESSION[setting('Auth.sessionConfig')['field']]['id']);
        $this->assertTrue($this->loggedInWith($_SESSION));
    }

    private function user(string $email, string $group): User
    {
        $users = model(UserModel::class, false);
        $users->save(new User(['email' => $email, 'password' => 'Trieda-Lipa-4821', 'active' => 1]));

        $user = $users->findById($users->getInsertID());
        $this->assertInstanceOf(User::class, $user);
        $user->addGroup($group);

        return $user;
    }
}
