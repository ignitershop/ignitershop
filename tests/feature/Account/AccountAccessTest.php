<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Testing\Orders\SignsUrls;
use IgniterShop\Users\Config\Auth;
use Tests\Support\Account\AccountFixtures;

/**
 * Who may see what in the account: guests are sent to sign in, and
 * another customer's addresses and orders do not exist.
 *
 * @internal
 */
final class AccountAccessTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;
    use SignsUrls;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $this->useSigningKey();
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();
        $this->restoreSigningKey();

        parent::tearDown();
    }

    public function testGuestsAreSentToSignIn(): void
    {
        foreach (['account', 'account/profile', 'account/addresses', 'account/orders', 'account/privacy', 'account/privacy/export'] as $path) {
            $result = $this->get($path);

            $result->assertRedirect();
            $this->assertSame(url_to('login'), $result->getRedirectUrl(), $path);
        }

        $this->post('account/privacy/delete', $this->withCsrf(['password' => 'x', 'confirm' => '1']))->assertRedirect();
        $this->seeNumRecords(0, 'customers', []);
    }

    public function testFirstVisitCreatesAndLinksTheCustomer(): void
    {
        $user = $this->makeCustomerUser('Nova@Example.com');

        $this->actingAs($user)->get('account')->assertOK();

        $customer = model(CustomerModel::class, false)->findByUserId((int) $user->id);
        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertSame('nova@example.com', $customer->email);

        // A second visit reuses it.
        $this->actingAs($user)->get('account/profile')->assertOK();
        $this->seeNumRecords(1, 'customers', ['user_id' => $user->id]);
    }

    public function testAGuestCustomerWithTheSameEmailIsLinked(): void
    {
        $guest = (new CustomerService())->findOrCreateForEmail('buyer@example.com', ['first_name' => 'Eva']);
        $user  = $this->makeCustomerUser('buyer@example.com');

        $this->actingAs($user)->get('account')->assertSee('Eva');

        $this->seeInDatabase('customers', ['id' => $guest->id, 'user_id' => $user->id]);
        $this->seeNumRecords(1, 'customers', ['email' => 'buyer@example.com']);
    }

    public function testDashboardGreetsAndListsRecentOrders(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->orderFor($user);

        $result = $this->actingAs($user)->get('account');

        $result->assertOK();
        $result->assertSee(lang('Account.dashboard.greeting', ['Jana']));
        $result->assertSee($order->number);
        $this->assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testDashboardWithoutANameDoesNotGreetByEmail(): void
    {
        $user = $this->makeCustomerUser('noname@example.com');

        $result = $this->actingAs($user)->get('account');

        $result->assertOK();
        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*' . preg_quote(esc(lang('Account.title')), '#') . '\s*</h1>#', (string) $result->getBody());
        $result->assertDontSee(lang('Account.dashboard.greeting', ['noname@example.com']));
        $result->assertSee(lang('Account.dashboard.shop'));
    }

    public function testAnotherCustomersAddressIsNotFound(): void
    {
        $owner = $this->makeCustomerUser();
        $this->actingAs($owner)->get('account')->assertOK();
        $ownerId = (int) model(CustomerModel::class, false)->findByUserId((int) $owner->id)?->id;
        $address = (new CustomerService())->addAddress($ownerId, $this->address());

        $this->actingAs($this->makeCustomerUser());

        $this->assertNotFound(fn () => $this->get('account/addresses/' . $address->id . '/edit'));
        $this->assertNotFound(fn () => $this->post('account/addresses/' . $address->id, $this->withCsrf([...$this->address(), 'name' => 'Hacker'])));
        $this->assertNotFound(fn () => $this->post('account/addresses/' . $address->id . '/default', $this->withCsrf()));
        $this->assertNotFound(fn () => $this->post('account/addresses/' . $address->id . '/delete', $this->withCsrf()));

        $this->seeInDatabase('customer_addresses', ['id' => $address->id, 'name' => 'Jana Nováková']);
    }

    public function testOwnOrdersOpenAndOthersAreNotFound(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $other = $this->makeCustomerUser('other@example.com');
        $mine  = $this->orderFor($user);
        $their = $this->orderFor($other);

        $this->actingAs($user);

        $this->get('account/orders/' . $mine->public_id)->assertRedirectTo(url_to('order-show', $mine->public_id));
        $this->assertNotFound(fn () => $this->get('account/orders/' . $their->public_id));
        $this->assertNotFound(fn () => $this->get('account/orders/01ARZ3NDEKTSV4RRFFQ69G5FAV'));

        $list = $this->get('account/orders');
        $list->assertSee($mine->number);
        $list->assertDontSee($their->number);
    }

    public function testAGuestOrderOfTheLinkedCustomerOpensThroughItsSignedLink(): void
    {
        $this->seedShop();
        $guestOrder = $this->placeOrder([$this->makeVariant('G-' . bin2hex(random_bytes(4)), 1000) => 1], ['email' => 'jana@example.com']);
        $user       = $this->makeCustomerUser('jana@example.com');

        $result = $this->actingAs($user)->get('account/orders/' . $guestOrder->public_id);

        $result->assertRedirect();
        $this->assertStringContainsString('orders/' . $guestOrder->public_id . '?', (string) $result->getRedirectUrl());
        $this->assertStringContainsString('signature=', (string) $result->getRedirectUrl());
        $this->actingAs($user)->get('account/orders')->assertSee($guestOrder->number);
    }

    public function testStaffLandInTheAdminAndCustomersInTheirAccount(): void
    {
        $customer = $this->makeCustomerUser();
        $this->actingAs($customer);
        $this->assertSame(site_url('account'), config(Auth::class)->loginRedirect());

        $staff = $this->makeCustomerUser();
        $staff->addGroup('admin');
        auth()->logout();
        $this->actingAs($staff);
        $this->assertSame(url_to('admin-dashboard'), config(Auth::class)->loginRedirect());

        // The page asked for before signing in still wins.
        session()->setTempdata('beforeLoginUrl', site_url('account/orders'), 300);
        $this->assertSame(site_url('account/orders'), config(Auth::class)->loginRedirect());
        session()->removeTempdata('beforeLoginUrl');
    }

    private function orderFor(User $user): Order
    {
        return $this->placeOrder(
            [$this->makeVariant('A-' . bin2hex(random_bytes(4)), 1000) => 1],
            ['email' => (string) $user->getEmail(), 'userId' => (int) $user->id],
        );
    }

    /**
     * @return array<string, string>
     */
    private function address(): array
    {
        return [
            'type'         => 'billing',
            'name'         => 'Jana Nováková',
            'street'       => 'Main Street 1',
            'city'         => 'Springfield',
            'zip'          => '12345',
            'country_code' => 'SK',
        ];
    }

    /**
     * @param callable(): mixed $request
     */
    private function assertNotFound(callable $request): void
    {
        try {
            $status = $request()->response()->getStatusCode();
        } catch (PageNotFoundException) {
            $status = 404;
        }

        $this->assertSame(404, $status);
    }
}
