<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Account\Config\Account as AccountConfig;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Account\Services\AccountDeletion;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Orders\Entities\Order;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Account\AccountFixtures;

/**
 * account/privacy: the data export and the deletion request.
 *
 * @internal
 */
final class PrivacyTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use CartFixtures;
    use FeatureTestTrait;
    use OrderFixtures;

    private User $user;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $this->seedShop();

        $this->user  = $this->makeCustomerUser('jana@example.com');
        $this->order = $this->placeOrder(
            [$this->makeVariant('P-' . bin2hex(random_bytes(4)), 1990) => 2],
            ['email' => 'jana@example.com', 'userId' => (int) $this->user->id],
        );
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();

        parent::tearDown();
    }

    public function testExportContainsOwnDataOnly(): void
    {
        $other      = $this->makeCustomerUser('other@example.com');
        $otherOrder = $this->placeOrder(
            [$this->makeVariant('Q-' . bin2hex(random_bytes(4)), 500) => 1],
            ['email' => 'other@example.com', 'userId' => (int) $other->id, 'firstName' => 'Ozzy'],
        );
        $customer = $this->customer();
        (new CustomerService())->addAddress((int) $customer->id, [
            'type' => 'shipping', 'name' => 'Jana Doma', 'street' => 'Linden Street 2', 'city' => 'Hillview', 'zip' => '34567', 'country_code' => 'SK',
        ]);
        (new CustomerService())->recordMarketingConsent((int) $customer->id, true);

        $result = $this->get('account/privacy/export');

        $result->assertOK();
        $this->assertStringStartsWith('application/json', $result->response()->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith('attachment; filename="my-shop-data-', $result->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));

        $body = (string) $result->response()->getBody();
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);

        $this->assertSame('jana@example.com', $data['account']['email']);
        $this->assertSame('jana@example.com', $data['customer']['email']);
        $this->assertSame('Jana', $data['customer']['first_name']);
        $this->assertSame('Jana Doma', $data['addresses'][0]['name']);
        $this->assertTrue($data['consents']['marketing']['granted']);
        $this->assertNotNull($data['consents']['marketing']['granted_at']);
        $this->assertSame($this->order->number, $data['consents']['terms'][0]['order_number']);
        $this->assertCount(1, $data['orders']);
        $this->assertSame($this->order->number, $data['orders'][0]['number']);
        $this->assertSame(2, $data['orders'][0]['items'][0]['quantity']);

        $this->assertStringNotContainsString('other@example.com', $body);
        $this->assertStringNotContainsString($otherOrder->number, $body);
        $this->assertStringNotContainsString('Ozzy', $body);
        $this->assertStringNotContainsString('password', $body);
        $this->assertStringNotContainsString('"id"', $body);

        // Only staff exports are audited.
        $this->dontSeeInDatabase('audit_logs', ['action' => 'customer.exported']);
    }

    public function testDeletionAsksForConfirmation(): void
    {
        $page = $this->get('account/privacy/delete');

        $page->assertOK();
        $page->assertSee(lang('Account.delete.confirm'));
        $this->assertStringContainsString('name="password"', (string) $page->response()->getBody());
    }

    public function testDeletionNeedsThePasswordAndTheTickedBox(): void
    {
        $this->post('account/privacy/delete', $this->withCsrf(['password' => 'wrong', 'confirm' => '1']))
            ->assertRedirectTo(url_to('account-delete-confirm'));
        $this->assertSame(['password' => lang('Account.password.wrongCurrent')], session()->getFlashdata('errors'));

        $this->post('account/privacy/delete', $this->withCsrf(['password' => $this->password]))
            ->assertRedirectTo(url_to('account-delete-confirm'));
        $this->assertSame(['confirm' => lang('Account.delete.confirmRequired')], session()->getFlashdata('errors'));

        $this->seeInDatabase('users', ['id' => $this->user->id]);
        $this->assertFalse($this->customer()->isAnonymised());
    }

    public function testDeletionAnonymisesTheCustomerDeletesTheUserAndKeepsOrders(): void
    {
        $customer = $this->customer();
        (new CustomerService())->addAddress((int) $customer->id, [
            'type' => 'billing', 'name' => 'Jana', 'street' => 'Main Street 1', 'city' => 'Springfield', 'zip' => '12345', 'country_code' => 'SK',
        ]);

        $result = $this->post('account/privacy/delete', $this->withCsrf(['password' => $this->password, 'confirm' => '1']));

        $result->assertRedirectTo(url_to('home'));
        $this->assertFalse(auth()->loggedIn());

        // The user is gone for good, with their identities.
        $this->assertNull(model(UserModel::class, false)->withDeleted()->find($this->user->id));
        $this->dontSeeInDatabase('auth_identities', ['user_id' => $this->user->id]);
        $this->dontSeeInDatabase('auth_identities', ['secret' => 'jana@example.com']);

        // The customer row stays, anonymised, without addresses.
        $anonymised = model(CustomerModel::class, false)->withDeleted()->find($customer->id);
        $this->assertInstanceOf(Customer::class, $anonymised);
        $this->assertTrue($anonymised->isAnonymised());
        $this->assertNull($anonymised->user_id);
        $this->assertNull($anonymised->first_name);
        $this->assertNotSame('jana@example.com', $anonymised->email);
        $this->dontSeeInDatabase('customer_addresses', ['customer_id' => $customer->id]);

        // The order is kept with its own snapshot.
        $this->seeInDatabase('orders', [
            'id'          => $this->order->id,
            'customer_id' => $customer->id,
            'user_id'     => null,
            'number'      => $this->order->number,
        ]);
        $this->seeInDatabase('order_items', ['order_id' => $this->order->id]);

        // Audited without a user: the user row is gone.
        $log = $this->db->table('audit_logs')->where(['action' => 'user.deleted', 'subject_type' => 'user', 'subject_id' => $this->user->id])->get()->getRowArray();
        $this->assertIsArray($log);
        $this->assertNull($log['user_id']);
        $this->assertSame(['by_customer' => ['from' => null, 'to' => 1]], self::sortedKeys((array) json_decode((string) $log['changes'], true)));
    }

    public function testDeletionRequestsAreRateLimited(): void
    {
        $limit = config(AccountConfig::class)->sensitiveAttemptsPerMinute;

        for ($i = 0; $i < $limit; $i++) {
            $this->post('account/privacy/delete', $this->withCsrf(['password' => 'wrong', 'confirm' => '1']))->assertRedirect();
        }

        $this->post('account/privacy/delete', $this->withCsrf(['password' => $this->password, 'confirm' => '1']))->assertStatus(429);
        $this->seeInDatabase('users', ['id' => $this->user->id]);
    }

    public function testStaffCannotDeleteTheirOwnAccount(): void
    {
        $this->user->addGroup('superadmin');

        // Account pages lead staff to their admin profile
        $this->get('account/privacy')->assertRedirectTo(url_to('admin-profile'));
        $this->get('account/privacy/delete')->assertRedirectTo(url_to('admin-profile'));
        $this->post('account/privacy/delete', $this->withCsrf(['password' => $this->password, 'confirm' => '1']))
            ->assertRedirectTo(url_to('admin-profile'));

        // Without that filter the controller's own guard still holds
        $filters = config('Filters');
        $saved   = $filters->filters;
        unset($filters->filters['staff-account']);
        Services::resetSingle('filters');

        try {
            $page = $this->get('account/privacy');
            $page->assertOK();
            $page->assertSee(lang('Account.delete.staff'));
            $page->assertDontSee(url_to('account-delete-confirm'));

            $this->get('account/privacy/delete')->assertRedirectTo(url_to('account-privacy'));
            $this->assertSame(lang('Account.delete.staff'), session()->getFlashdata('error'));

            $this->post('account/privacy/delete', $this->withCsrf(['password' => $this->password, 'confirm' => '1']))
                ->assertRedirectTo(url_to('account-privacy'));
            $this->assertSame(lang('Account.delete.staff'), session()->getFlashdata('error'));
        } finally {
            $filters->filters = $saved;
            Services::resetSingle('filters');
        }

        $this->assertTrue(auth()->loggedIn());
        $this->seeInDatabase('users', ['id' => $this->user->id]);
        $this->assertFalse($this->customer()->isAnonymised());

        $this->expectException(AccountException::class);
        (new AccountDeletion())->delete($this->user);
    }

    private function customer(): Customer
    {
        $customer = model(CustomerModel::class, false)->findByUserId((int) $this->user->id);

        if (! $customer instanceof Customer) {
            $this->get('account');
            $customer = model(CustomerModel::class, false)->findByUserId((int) $this->user->id);
        }

        $this->assertInstanceOf(Customer::class, $customer);

        return $customer;
    }
}
