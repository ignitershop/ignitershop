<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;

/**
 * Staff and customer accounts are kept apart: the storefront's "Register"
 * and login link do not turn the e-mail of a staff account into a customer,
 * and they answer for it as for any other existing account.
 *
 * @internal
 */
final class StaffEmailIsNotACustomerTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    /**
     * @var MockEmail&object{sent: list<string>}
     */
    private MockEmail $mailer;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        Services::resetSingle('throttler');
        $this->mailer = new class (config(Email::class)) extends MockEmail {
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
        Services::injectMock('email', $this->mailer);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Services::resetSingle('auth');
        Services::resetSingle('email');

        parent::tearDown();
    }

    public function testRegisteringWithAStaffEmailAnswersAsForAnyExistingAccount(): void
    {
        $staff    = $this->user('admin');
        $customer = $this->user('customer');
        $users    = model(UserModel::class)->countAllResults();

        $this->register((string) $staff->email)->assertSessionHas('errors');
        $forStaff = $this->sessionErrors();
        $this->register((string) $customer->email)->assertSessionHas('errors');
        $forCustomer = $this->sessionErrors();

        $this->assertArrayHasKey('email', $forStaff);
        $this->assertSame(
            $forCustomer,
            $forStaff,
            'The error for a staff e-mail differs from the one for a customer e-mail.',
        );
        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testAnotherSpellingOfAStaffEmailDoesNotRegister(): void
    {
        $staff = $this->user('superadmin');
        $users = model(UserModel::class)->countAllResults();

        $this->register(strtoupper((string) $staff->email))->assertSessionHas('errors');

        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertSame(['superadmin'], $this->reload($staff)->getGroups());
        $this->dontSeeInDatabase('customers', []);
    }

    public function testALoginLinkForAStaffEmailAnswersAsForAnyOtherAddress(): void
    {
        $staff   = $this->user('admin');
        $message = esc(lang('Users.magicLinkSent', [(int) ceil(setting('Auth.magicLinkLifetime') / 60)]));

        $forStaff   = $this->requestLink((string) $staff->email);
        $forUnknown = $this->requestLink('nobody-' . bin2hex(random_bytes(4)) . '@example.com');

        foreach ([$forStaff, $forUnknown] as $result) {
            $result->assertOK();
            $result->assertSee($message);
            $this->assertNull($result->getRedirectUrl());
        }

        // The staff account stays what it was: no customer group, no customer record
        $reloaded = $this->reload($staff);
        $this->assertSame(['admin'], $reloaded->getGroups());
        $this->assertTrue(StaffService::isStaff($reloaded));
        $this->dontSeeInDatabase('customers', []);
    }

    public function testALoginLinkIsMailedToAStaffAddressAsToACustomerOne(): void
    {
        $staff    = $this->user('admin');
        $customer = $this->user('customer');

        $this->requestLink((string) $staff->email)->assertOK();
        $this->requestLink((string) $customer->email)->assertOK();

        $this->assertSame([(string) $staff->email, (string) $customer->email], $this->mailer->sent);
    }

    private function register(string $email): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');
        Services::resetSingle('throttler');

        return $this->withSession([$tokenName => $hash])->post('register', [
            'email'            => $email,
            'username'         => 'owner' . bin2hex(random_bytes(3)),
            'password'         => 'Trieda-Lipa-4821-x',
            'password_confirm' => 'Trieda-Lipa-4821-x',
            $tokenName         => $hash,
        ]);
    }

    private function requestLink(string $email): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');
        Services::resetSingle('throttler');

        return $this->withSession([$tokenName => $hash])->post('login/magic-link', ['email' => $email, $tokenName => $hash]);
    }

    /**
     * @return array<string, string>
     */
    private function sessionErrors(): array
    {
        $errors = session()->getFlashdata('errors');

        return is_array($errors) ? $errors : [];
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
