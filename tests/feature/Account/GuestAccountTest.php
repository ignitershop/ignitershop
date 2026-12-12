<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Shield\Entities\UserIdentity;
use Closure;
use CodeIgniter\Config\Services;
use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCache;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Email;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Account\Services\GuestAccountService;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Config\Orders as OrdersConfig;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Orders\Libraries\OrderLinks;
use IgniterShop\Orders\Models\OrderModel;
use IgniterShop\Pages\Database\Seeds\LegalPagesSeeder;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Users\Libraries\PasswordlessAccount;
use IgniterShop\Users\Models\UserModel;

/**
 * An account for a guest who ordered: offered on the order page only while
 * the order's address has no account, created only when the link mailed to
 * that address is used, and then with this order and the earlier guest
 * orders of the address in it.
 *
 * @internal
 */
final class GuestAccountTest extends DatabaseTestCase
{
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;

    private const string EMAIL = 'jana@example.com';

    /**
     * The rollback of the account's own transaction is the point of this one.
     *
     * @var list<string>
     */
    protected array $testsWithoutTransaction = ['testAFailedLinkOfTheAccountToTheOrdersCustomerRollsBackEverything'];

    /**
     * @var MockEmail&object{sent: list<string>, bodies: list<string>}
     */
    private MockEmail $mailer;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        auth()->logout();
        $this->seedShop();
        $this->seed(LegalPagesSeeder::class);
        $this->withCartCookie(null);
        $this->useSigningKey();
        $this->variantId = $this->makeVariant('A-1', 1000);

        // A fresh rate limit for every test
        Services::injectMock('cache', new MockCache());
        Services::resetSingle('throttler');

        $this->mailer = new class (config(Email::class)) extends MockEmail {
            /**
             * @var list<string>
             */
            public array $sent = [];

            /**
             * @var list<string>
             */
            public array $bodies = [];

            public function send($autoClear = true)
            {
                $this->sent[]   = implode(',', (array) $this->recipients);
                $this->bodies[] = (string) $this->body;

                return parent::send($autoClear);
            }
        };
        Services::injectMock('email', $this->mailer);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $_SESSION = [];
        auth()->logout();
        $this->restoreSigningKey();
        Services::resetSingle('cache');
        Services::resetSingle('throttler');
        Services::resetSingle('email');
        Services::resetSingle('auth');

        parent::tearDown();
    }

    public function testTheOrderPageOffersAnAccountToAGuestWhoseAddressHasNone(): void
    {
        $order = $this->guestOrder();

        $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));

        $result->assertOK();
        $this->assertStringContainsString('data-guest-account="offer"', $this->html($result));
        $result->assertSee(lang('Account.guest.create'));
        $this->assertStringContainsString('account-link', (string) $result->response()->getBody());
    }

    public function testAnAddressWithAnAccountIsToldToSignInAndStaffLookTheSame(): void
    {
        $customerOrder = $this->guestOrder('customer@example.com');
        $staffOrder    = $this->guestOrder('boss@example.com');
        $this->account('customer@example.com', 'customer');
        $this->account('boss@example.com', 'admin');

        $pages = [];

        foreach ([$customerOrder, $staffOrder] as $order) {
            $result = $this->get($this->relativeUrl((new OrderLinks())->signedUrl($order)));
            $result->assertOK();
            $this->assertStringContainsString('data-guest-account="sign-in"', $this->html($result));
            $result->assertSee(lang('Account.guest.signInBody'));
            $result->assertDontSee(lang('Account.guest.create'));
            $pages[] = $this->card((string) $result->response()->getBody());
        }

        $this->assertSame($pages[0], $pages[1], 'A staff address must not look different from a customer address.');
    }

    public function testNothingIsOfferedToASignedInVisitorOrForAnOrderInAnAccount(): void
    {
        $order = $this->guestOrder();
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        $user = $this->account('other@example.com', 'customer');
        $this->assertStringNotContainsString('data-guest-account', $this->html($this->actingAs($user)->get($url)));
        auth()->logout();

        model(OrderModel::class, false)->update($order->id, ['user_id' => $user->id]);
        $this->assertStringNotContainsString('data-guest-account', $this->html($this->get($url)));
    }

    public function testNothingIsOfferedWhereAccountsCannotBeMade(): void
    {
        $order = $this->guestOrder();
        $url   = $this->relativeUrl((new OrderLinks())->signedUrl($order));

        foreach (['allowRegistration', 'allowMagicLinkLogins'] as $setting) {
            setting("Auth.{$setting}", false);

            try {
                $this->assertStringNotContainsString('data-guest-account', $this->html($this->get($url)));
                $this->assertSame(GuestAccountService::NONE, (new GuestAccountService())->stateFor($order));
            } finally {
                setting("Auth.{$setting}", true);
            }
        }
    }

    public function testAskingMailsOneLinkToTheOrdersOwnAddressAndCreatesNothing(): void
    {
        $order = $this->guestOrder();
        $users = model(UserModel::class)->countAllResults();

        $result = $this->postSigned((new GuestAccountService())->requestUrl($order));

        $result->assertOK();
        $result->assertSee(lang('Account.guest.sent', [(int) ceil((int) setting('Auth.magicLinkLifetime') / 60)]));
        $this->assertSame([self::EMAIL], $this->mailer->sent);
        $this->assertMatchesRegularExpression('~/orders/' . $order->public_id . '/account/[0-9a-f]{64}\?~', (string) $this->mailer->bodies[0]);
        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testTheAnswerIsTheSameWhateverTheState(): void
    {
        $offer    = $this->guestOrder('new@example.com');
        $existing = $this->guestOrder('customer@example.com');
        $staff    = $this->guestOrder('boss@example.com');
        $this->account('customer@example.com', 'customer');
        $this->account('boss@example.com', 'admin');
        $service = new GuestAccountService();

        $bodies = [];

        foreach ([$offer, $existing, $staff] as $order) {
            $result = $this->postSigned($service->requestUrl($order));
            $result->assertOK();
            $bodies[] = $this->withoutTokens((string) $result->response()->getBody());
        }

        $this->assertSame($bodies[0], $bodies[1]);
        $this->assertSame($bodies[0], $bodies[2]);
        // Only the address without an account got a mail
        $this->assertSame(['new@example.com'], $this->mailer->sent);
    }

    public function testAskingNeedsAValidSignatureOfThatOrder(): void
    {
        $order = $this->guestOrder();
        $other = $this->guestOrder('eva@example.com');
        $this->expectNoMailAfter(function () use ($order, $other): void {
            $signed = (new GuestAccountService())->requestUrl($order);

            // No signature, a tampered one, the order's page link, and another order's signature
            $urls = [
                site_url('orders/' . $order->public_id . '/account-link'),
                $signed . 'x',
                (new OrderLinks())->signedUrl($order),
                str_replace($order->public_id, $other->public_id, $signed),
            ];

            foreach ($urls as $url) {
                $this->assertTrue($this->isNotFound($url), $url);
            }
        });
    }

    public function testAskingAgainIsThrottledPerOrderAndPerAddress(): void
    {
        $first   = $this->guestOrder();
        $second  = $this->guestOrder();
        $service = new GuestAccountService();

        $this->postSigned($service->requestUrl($first))->assertOK();
        $this->postSigned($service->requestUrl($first))->assertOK();
        // Another order of the same address is held back by the address
        $this->postSigned($service->requestUrl($second))->assertOK();

        $this->assertSame([self::EMAIL], $this->mailer->sent);

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.authMailCooldown') + config(OrdersConfig::class)->linkResendCooldown + 1));
        $this->postSigned($service->requestUrl($second))->assertOK();

        $this->assertCount(2, $this->mailer->sent);
    }

    public function testAClientThatAsksTooOftenGetsNoMoreMail(): void
    {
        $service = new GuestAccountService();

        for ($i = 0; $i < 7; $i++) {
            $this->postSigned($service->requestUrl($this->guestOrder('guest' . $i . '@example.com')))->assertOK();
        }

        $this->assertCount(5, $this->mailer->sent);
    }

    public function testTheLinkShowsWhatAnAccountIsAndCreatesNothingUntilConfirmed(): void
    {
        $order = $this->guestOrder();
        $users = model(UserModel::class)->countAllResults();

        $result = $this->get($this->relativeUrl((new GuestAccountService())->confirmUrl($order)));

        $result->assertOK();
        $this->assertStringContainsString('data-guest-account-page="confirm"', $this->html($result));
        $result->assertSee(lang('Account.guest.confirmNotice', [self::EMAIL, 1]));
        $result->assertSee(lang('Account.guest.privacy'));
        $result->assertSee(lang('Account.guest.confirm'));
        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
    }

    public function testConfirmingCreatesTheAccountAndBringsInTheOrders(): void
    {
        $order   = $this->guestOrder();
        $earlier = $this->guestOrder();
        $other   = $this->guestOrder('eva@example.com');

        $result = $this->postSigned((new GuestAccountService())->confirmUrl($order));

        $result->assertRedirectTo(url_to('account-orders'));
        $user = model(UserModel::class)->findByCredentials(['email' => self::EMAIL]);
        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->isActivated());
        $this->assertSame(['customer'], $user->getGroups());
        $this->assertTrue(PasswordlessAccount::is($user));

        $customer = model(CustomerModel::class, false)->findByUserId((int) $user->id);
        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertSame($customer->id, $this->orderRow($order)->customer_id);
        $this->assertSame($customer->id, $this->orderRow($earlier)->customer_id);
        $this->assertNotSame($customer->id, $this->orderRow($other)->customer_id);
        $this->seeInDatabase('customers', ['email' => 'eva@example.com', 'user_id' => null]);

        $this->assertTrue($this->signedIn());
        // The order shows in the new account's list
        $this->assertCount(2, array_filter(
            (new AccountService())->allOrders($customer, $user),
            static fn (Order $row): bool => in_array((int) $row->id, [(int) $order->id, (int) $earlier->id], true),
        ));
    }

    public function testAUsedLinkCreatesNothingAndSignsNobodyIn(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);

        $this->postSigned($url)->assertRedirectTo(url_to('account-orders'));
        $users = model(UserModel::class)->countAllResults();

        $_SESSION = [];
        auth()->logout();
        Services::resetSingle('auth');

        foreach ([$this->get($this->relativeUrl($url)), $this->postSigned($url)] as $result) {
            $result->assertOK();
            $this->assertStringContainsString('data-guest-account-page="signIn"', $this->html($result));
        }

        $this->assertFalse($this->signedIn());
        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testAnExpiredLinkDoesNothing(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);
        $users = model(UserModel::class)->countAllResults();

        Time::setTestNow(Time::now()->addSeconds((int) setting('Auth.magicLinkLifetime') + 5));

        $this->get($this->relativeUrl($url))->assertStatus(410);
        $this->postSigned($url)->assertStatus(410);

        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
    }

    public function testATamperedLinkIsRefused(): void
    {
        $order = $this->guestOrder();
        $other = $this->guestOrder('eva@example.com');
        $url   = (new GuestAccountService())->confirmUrl($order);
        $users = model(UserModel::class)->countAllResults();

        foreach ([$url . 'x', str_replace($order->public_id, $other->public_id, $url), site_url('orders/' . $order->public_id . '/account')] as $bad) {
            $this->assertTrue($this->isNotFound($bad), $bad);
        }

        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testAStaffAddressNeverGetsAnAccountOrALogin(): void
    {
        $order = $this->guestOrder('boss@example.com');
        $staff = $this->account('boss@example.com', 'admin');
        $users = model(UserModel::class)->countAllResults();

        $url = (new GuestAccountService())->confirmUrl($order);

        foreach ([$this->get($this->relativeUrl($url)), $this->postSigned($url)] as $result) {
            $this->assertStringContainsString('data-guest-account-page="signIn"', $this->html($result));
        }

        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
        $this->assertNull(model(CustomerModel::class, false)->findByUserId((int) $staff->id));
        $this->seeInDatabase('customers', ['email' => 'boss@example.com', 'user_id' => null]);
    }

    public function testAnAddressWithAnAccountAttachesNothingWithoutASignIn(): void
    {
        $order = $this->guestOrder('customer@example.com');
        $user  = $this->account('customer@example.com', 'customer');

        $result = $this->postSigned((new GuestAccountService())->confirmUrl($order));

        $this->assertStringContainsString('data-guest-account-page="signIn"', $this->html($result));
        $this->assertFalse($this->signedIn());
        $this->seeInDatabase('customers', ['email' => 'customer@example.com', 'user_id' => null]);
        $this->assertNull(model(CustomerModel::class, false)->findByUserId((int) $user->id));
    }

    public function testTheNewAccountCanChooseAPasswordWithoutTheCurrentOneRightAfterwards(): void
    {
        $user   = $this->createdAccount();
        $before = $this->mailer->sent;

        $this->actingAs($user)->withSession(['passwordless_proven' => ['user' => (int) $user->id, 'until' => time() + 60]])->get('account/profile')->assertSee(lang('Account.password.passwordless'));

        $result = $this->postAs($user, 'account/profile/password', ['password' => 'Trieda-Lipa-4821-x', 'password_confirm' => 'Trieda-Lipa-4821-x'], ['passwordless_proven' => ['user' => (int) $user->id, 'until' => time() + 60]]);

        $result->assertRedirectTo(url_to('account-profile'));
        $this->assertFalse(PasswordlessAccount::is($user));
        // A notice goes to the address
        $this->assertSame([...$before, self::EMAIL], $this->mailer->sent);

        // From now on the current password is asked for, like for any account
        $again = $this->postAs($user, 'account/profile/password', ['password' => 'Lipa-Trieda-9132-y', 'password_confirm' => 'Lipa-Trieda-9132-y']);
        $again->assertSessionHas('errors');
    }

    public function testWithoutARecentProofOfTheAddressTheFirstPasswordIsRefused(): void
    {
        $user   = $this->createdAccount();
        $before = $this->mailer->sent;
        $data   = ['password' => 'Trieda-Lipa-4821-x', 'password_confirm' => 'Trieda-Lipa-4821-x'];

        foreach ([[], ['passwordless_proven' => ['user' => (int) $user->id, 'until' => time() - 1]]] as $session) {
            $result = $this->postAs($user, 'account/profile/password', $data, $session);

            $result->assertSessionHas('errors');
            $this->assertTrue(PasswordlessAccount::is($user));
        }

        $page = $this->actingAs($user)->get('account/profile');
        $this->assertStringContainsString(lang('Account.password.useLoginLink'), $this->html($page));
        $this->assertSame($before, $this->mailer->sent);
    }

    public function testUsingALoginLinkProvesTheAddressAgain(): void
    {
        $user     = $this->createdAccount();
        $_SESSION = [];
        auth()->logout();
        Services::resetSingle('auth');

        helper('text');
        $token = random_string('crypto', 20);
        model(UserIdentityModel::class)->insert([
            'user_id' => $user->id,
            'type'    => Session::ID_TYPE_MAGIC_LINK,
            'secret'  => $token,
            'expires' => Time::now()->addMinutes(10),
        ]);

        $this->withSession([])->get('login/verify-magic-link?token=' . $token);

        $this->assertTrue(PasswordlessAccount::recentlyProven($user));
    }

    public function testABogusLoginLinkOpenedWhileSignedInDoesNotOpenTheWindow(): void
    {
        $user = $this->createdAccount();
        $data = ['password' => 'Trieda-Lipa-4821-x', 'password_confirm' => 'Trieda-Lipa-4821-x'];

        $this->actingAs($user)->get('login/verify-magic-link?token=bogus-token');
        $this->assertFalse(PasswordlessAccount::recentlyProven($user));

        $this->postAs($user, 'account/profile/password', $data)->assertSessionHas('errors');
        $this->assertTrue(PasswordlessAccount::is($user));
    }

    public function testTheProofOfOneUserDoesNotOpenTheWindowForAnother(): void
    {
        $user  = $this->createdAccount();
        $other = $this->account('other@example.com', 'customer');
        PasswordlessAccount::mark($other);

        $result = $this->postAs($other, 'account/profile/password', ['password' => 'Trieda-Lipa-4821-x', 'password_confirm' => 'Trieda-Lipa-4821-x'], ['passwordless_proven' => ['user' => (int) $user->id, 'until' => time() + 60]]);

        $result->assertSessionHas('errors');
        $this->assertTrue(PasswordlessAccount::is($other));
    }

    public function testAnotherUsersLoginLinkOpenedWhileSignedInChangesNothing(): void
    {
        $user  = $this->createdAccount();
        $other = $this->account('other@example.com', 'customer');

        helper('text');
        $token = random_string('crypto', 20);
        model(UserIdentityModel::class)->insert(['user_id' => $user->id, 'type' => Session::ID_TYPE_MAGIC_LINK, 'secret' => $token, 'expires' => Time::now()->addMinutes(10)]);

        $result = $this->actingAs($other)->get('login/verify-magic-link?token=' . $token);

        $result->assertRedirectTo(url_to('account'));
        $result->assertSessionHas('error', lang('Users.magicLink.signedInAsAnother'));
        $this->assertSame((int) $other->id, (int) auth()->id());
        $this->assertInstanceOf(UserIdentity::class, model(UserIdentityModel::class)->getIdentityBySecret(Session::ID_TYPE_MAGIC_LINK, $token));
        $this->assertFalse(PasswordlessAccount::recentlyProven($user));
    }

    public function testAnUnknownLoginLinkOpenedWhileSignedInChangesNothing(): void
    {
        $other = $this->account('other@example.com', 'customer');

        $result = $this->actingAs($other)->get('login/verify-magic-link?token=bogus-token');

        $result->assertRedirectTo(url_to('account'));
        $this->assertSame((int) $other->id, (int) auth()->id());
    }

    public function testTheSameUsersLoginLinkOpenedWhileSignedInStillWorks(): void
    {
        $user = $this->createdAccount();

        helper('text');
        $token = random_string('crypto', 20);
        model(UserIdentityModel::class)->insert(['user_id' => $user->id, 'type' => Session::ID_TYPE_MAGIC_LINK, 'secret' => $token, 'expires' => Time::now()->addMinutes(10)]);

        $result = $this->actingAs($user)->get('login/verify-magic-link?token=' . $token);

        $this->assertNotSame(500, $result->response()->getStatusCode());
        $this->assertSame((int) $user->id, (int) auth()->id());
        $this->assertNull(model(UserIdentityModel::class)->getIdentityBySecret(Session::ID_TYPE_MAGIC_LINK, $token));
    }

    public function testTheLockedPasswordFormOffersToSignOutAndGetALoginLink(): void
    {
        $user = $this->createdAccount();

        $page = $this->actingAs($user)->get('account/profile');
        $this->assertStringContainsString(url_to('account-login-link'), html_entity_decode($this->html($page)));

        $result = $this->postAs($user, 'account/profile/login-link', []);

        $result->assertRedirectTo(url_to('magic-link'));
        $this->assertFalse($this->signedIn());
    }

    public function testAFailedLinkOfTheAccountToTheOrdersCustomerRollsBackEverything(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);
        $users = model(UserModel::class)->countAllResults();
        $done  = false;

        // The address's customer disappears while the account is made (what a race would do)
        $race = static function (Query $query) use (&$done): void {
            if (! $done && str_contains((string) $query, 'auth_identities') && str_contains((string) $query, 'passwordless')) {
                $done = true;
                db_connect()->table('customers')->where('email', self::EMAIL)->update(['anonymised_at' => date('Y-m-d H:i:s')]);
            }
        };
        Events::on('DBQuery', $race);

        try {
            $this->postSigned($url)->assertStatus(410);
        } finally {
            Events::removeListener('DBQuery', $race);
        }

        $this->assertTrue($done, 'The race was not triggered.');
        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => self::EMAIL]));
        $this->assertFalse($this->signedIn());
    }

    public function testALinkStopsWorkingWhenTheOrderAddressChanges(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);
        $users = model(UserModel::class)->countAllResults();

        // Support corrects the address after the mail went out
        model(OrderModel::class, false)->update($order->id, ['email' => 'right@example.com']);

        $this->get($this->relativeUrl($url))->assertStatus(410);
        $this->postSigned($url)->assertStatus(410);

        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
    }

    public function testALinkStopsWorkingWhenTheOrderMovesToAnotherCustomer(): void
    {
        $order = $this->guestOrder();
        $other = $this->guestOrder('eva@example.com');
        $url   = (new GuestAccountService())->confirmUrl($order);

        model(OrderModel::class, false)->update($order->id, ['customer_id' => $other->customer_id]);

        $this->postSigned($url)->assertStatus(410);
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => self::EMAIL]));
    }

    public function testAnAccountThatAppearsAfterTheMailIsNotReplaced(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);

        // An unactivated registration for the address, made after the link went out
        $users = model(UserModel::class);
        $users->save(new User(['email' => self::EMAIL, 'password' => 'Trieda-Lipa-4821', 'active' => false]));
        $count = $users->countAllResults();

        $result = $this->postSigned($url);

        $this->assertStringContainsString('data-guest-account-page="signIn"', $this->html($result));
        $this->assertSame($count, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
    }

    public function testARemovedAccountKeepsTheAddressAndTheLinkAnswersGone(): void
    {
        $order   = $this->guestOrder();
        $url     = (new GuestAccountService())->confirmUrl($order);
        $removed = $this->account(self::EMAIL, 'customer');
        model(UserModel::class)->delete($removed->id);
        $users = model(UserModel::class)->countAllResults();

        $this->assertSame(GuestAccountService::NONE, (new GuestAccountService())->stateFor($order));
        $this->postSigned($url)->assertStatus(410);

        $this->assertSame($users, model(UserModel::class)->countAllResults());
        $this->assertFalse($this->signedIn());
    }

    public function testAnOlderCustomerThatIsNotAGuestMeansNoOfferAndNoAccount(): void
    {
        $someone = $this->account('someone@example.com', 'customer');
        model(CustomerModel::class, false)->insert(['email' => self::EMAIL, 'user_id' => $someone->id]);
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);
        $users = model(UserModel::class)->countAllResults();

        $this->assertSame(GuestAccountService::NONE, (new GuestAccountService())->stateFor($order));
        $this->postSigned($url)->assertStatus(410);

        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testTheSignaturesOfTheOrderPageAndTheRequestFormDoNotOpenTheConfirmRoute(): void
    {
        $order   = $this->guestOrder();
        $service = new GuestAccountService();
        $path    = 'orders/' . $order->public_id . '/account/' . $service->binding($order);
        $users   = model(UserModel::class)->countAllResults();

        foreach ([(new OrderLinks())->signedUrl($order), $service->requestUrl($order)] as $signed) {
            $query = (string) parse_url($signed, PHP_URL_QUERY);

            $this->assertTrue($this->isNotFound(site_url($path) . '?' . $query), $signed);
        }

        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testASignedInVisitorKeepsTheirSession(): void
    {
        $order = $this->guestOrder();
        $url   = (new GuestAccountService())->confirmUrl($order);
        $user  = $this->account('other@example.com', 'customer');
        $users = model(UserModel::class)->countAllResults();

        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));
        Services::resetSingle('security');
        $result = $this->actingAs($user)->withSession([$tokenName => $hash])->post($this->relativeUrl($url), [$tokenName => $hash]);

        $result->assertRedirectTo(url_to('account'));
        $this->assertSame($users, model(UserModel::class)->countAllResults());
    }

    public function testAnOrdinaryAccountStillNeedsItsCurrentPassword(): void
    {
        $user = $this->account('jana2@example.com', 'customer');

        $result = $this->postAs($user, 'account/profile/password', ['password' => 'Trieda-Lipa-4821-x', 'password_confirm' => 'Trieda-Lipa-4821-x']);

        $result->assertSessionHas('errors');
    }

    private function guestOrder(string $email = self::EMAIL): Order
    {
        return $this->placeOrder([$this->variantId => 1], ['email' => $email]);
    }

    private function account(string $email, string $group): User
    {
        $users = model(UserModel::class);
        $users->save(new User(['email' => $email, 'password' => 'Trieda-Lipa-4821', 'active' => true]));
        /** @var User $user */
        $user = $users->findById($users->getInsertID());
        $user->addGroup($group);

        return $user;
    }

    private function orderRow(Order $order): Order
    {
        $row = model(OrderModel::class, false)->find($order->id);
        $this->assertInstanceOf(Order::class, $row);

        return $row;
    }

    private function signedIn(): bool
    {
        return isset($_SESSION[setting('Auth.sessionConfig')['field']]);
    }

    /**
     * Posts a form to a (signed) URL with the CSRF token it would carry.
     */
    private function postSigned(string $url): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');
        Services::resetSingle('auth');

        return $this->withSession([$tokenName => $hash])->post($this->relativeUrl($url), [$tokenName => $hash]);
    }

    /**
     * Whether posting to the URL answers 404 (the router's exception included).
     */
    private function isNotFound(string $url): bool
    {
        try {
            return $this->postSigned($url)->response()->getStatusCode() === 404;
        } catch (PageNotFoundException) {
            return true;
        }
    }

    private function createdAccount(): User
    {
        $this->postSigned((new GuestAccountService())->confirmUrl($this->guestOrder()));
        $user = model(UserModel::class)->findByCredentials(['email' => self::EMAIL]);
        $this->assertInstanceOf(User::class, $user);

        $_SESSION = [];
        auth()->logout();
        Services::resetSingle('auth');

        return $user;
    }

    /**
     * @param array<string, string> $data
     * @param array<string, mixed>  $session
     */
    private function postAs(User $user, string $uri, array $data, array $session = []): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));

        Services::resetSingle('security');

        return $this->actingAs($user)->withSession([...$session, $tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
    }

    private function html(TestResponse $result): string
    {
        return (string) $result->response()->getBody();
    }

    private function card(string $body): string
    {
        preg_match('~<section[^>]*data-guest-account.*?</section>~s', $body, $match);

        return $this->withoutTokens($match[0] ?? '');
    }

    private function withoutTokens(string $body): string
    {
        // The page's own content; the CSRF token, the nonces and the debug view markers differ between requests
        $body = preg_match('~<main.*?</main>~s', $body, $main) === 1 ? $main[0] : $body;
        $body = (string) preg_replace('~<!-- DEBUG-VIEW [A-Z]+ \d+ [^>]*-->~', '', $body);

        return (string) preg_replace('~[0-9a-f]{32}~', '', $body);
    }

    /**
     * @param Closure(): void $action
     */
    private function expectNoMailAfter(Closure $action): void
    {
        $action();

        $this->assertSame([], $this->mailer->sent);
    }
}
