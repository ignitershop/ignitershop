<?php

declare(strict_types=1);

namespace Tests\Feature\Customers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Testing\AdminFeatureTestCase;
use IgniterShop\Testing\Cart\CartFixtures;
use IgniterShop\Testing\Orders\OrderFixtures;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Account\AccountFixtures;

/**
 * admin/customers: list, detail, edit, export and the GDPR erasure.
 *
 * @internal
 */
final class AdminCustomersTest extends AdminFeatureTestCase
{
    use AccountFixtures;
    use CartFixtures;
    use OrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAccountServices();
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();

        parent::tearDown();
    }

    public function testGuestCustomerAndStaffWithoutThePermissionAreDenied(): void
    {
        $customer = $this->customer('jana@example.com');

        $guest = $this->get('admin/customers');
        $guest->assertRedirect();
        $this->assertStringContainsString('login', $guest->getRedirectUrl() ?? '');

        $this->actingAs($this->userInGroup('customer'))->get('admin/customers')->assertRedirect();

        $staff = $this->makeUser();
        $staff->addPermission('admin.access');
        $this->actingAs($staff)->get('admin/customers/' . $customer->id)->assertRedirect();
        $this->actingAs($staff)->get('admin/customers/' . $customer->id . '/export')->assertRedirect();

        $this->postAs($staff, 'admin/customers/' . $customer->id, ['email' => 'hacked@example.com'])->assertRedirect();
        $this->seeInDatabase('customers', ['id' => $customer->id, 'email' => 'jana@example.com']);
    }

    public function testListSearchesByNameEmailCompanyAndCompanyId(): void
    {
        $jana  = $this->customer('jana@example.com', ['first_name' => 'Jana', 'last_name' => 'Nováková']);
        $firma = $this->customer('info@buyer.example', ['company_name' => 'Demo Ltd', 'company_id' => '12345678']);
        $peter = $this->customer('peter@example.com', ['first_name' => 'Peter']);

        $all = $this->actingAs($this->admin())->get('admin/customers');
        $all->assertOK();
        $all->assertSeeLink(lang('Customers.admin.nav'));
        $all->assertSee('jana@example.com');
        $all->assertSee('info@buyer.example');
        $all->assertSee('peter@example.com');

        // Every word has to match; accents don't matter.
        $byName = $this->actingAs($this->admin())->get('admin/customers?q=jana+novakova');
        $byName->assertSee('jana@example.com');
        $byName->assertDontSee('peter@example.com');

        $byEmail = $this->actingAs($this->admin())->get('admin/customers?q=PETER@');
        $byEmail->assertSee('peter@example.com');
        $byEmail->assertDontSee('jana@example.com');

        $byCompany = $this->actingAs($this->admin())->get('admin/customers?q=demo');
        $byCompany->assertSee('info@buyer.example');
        $byCompany->assertDontSee('jana@example.com');

        $byCompanyId = $this->actingAs($this->admin())->get('admin/customers?q=1234');
        $byCompanyId->assertSee('info@buyer.example');
        $byCompanyId->assertDontSee('peter@example.com');

        $this->actingAs($this->admin())->get('admin/customers?q=nobody-here')->assertSee(lang('Customers.admin.empty'));
        $this->assertNotNull($jana->id);
        $this->assertNotNull($firma->id);
        $this->assertNotNull($peter->id);
    }

    public function testListShowsTheOrderCountAndRevenueFromOrders(): void
    {
        $this->seedShop();
        $order = $this->placeOrder([$this->makeVariant('LIST-1', 1990) => 2], ['email' => 'buyer@example.com']);

        $result = $this->actingAs($this->admin())->get('admin/customers');

        $result->assertOK();
        $result->assertSee('<th class="text-end">' . esc(lang('Orders.customer.columns.revenue')) . '</th>');
        $result->assertSee('<td class="text-end">1</td>');
        $result->assertSee('<td class="text-end">' . esc(format_money($order->total_gross)) . '</td>');
    }

    public function testListFiltersByAccountConsentAndAnonymisation(): void
    {
        $user       = $this->makeCustomerUser('member@example.com');
        $member     = $this->customer('member@example.com', ['user_id' => (int) $user->id]);
        $subscriber = $this->customer('subscriber@example.com');
        (new CustomerService())->recordMarketingConsent((int) $subscriber->id, true);
        $gone = $this->customer('gone@example.com');
        (new CustomerService())->anonymise((int) $gone->id);

        $withAccount = $this->actingAs($this->admin())->get('admin/customers?account=yes');
        $withAccount->assertSee('member@example.com');
        $withAccount->assertDontSee('subscriber@example.com');

        $guests = $this->actingAs($this->admin())->get('admin/customers?account=no');
        $guests->assertSee('subscriber@example.com');
        $guests->assertDontSee('member@example.com');

        $consent = $this->actingAs($this->admin())->get('admin/customers?consent=yes');
        $consent->assertSee('subscriber@example.com');
        $consent->assertDontSee('member@example.com');

        $anonymised = $this->actingAs($this->admin())->get('admin/customers?anonymised=yes');
        $anonymised->assertSee('anonymised-' . $gone->id . '@anonymised.invalid');
        $anonymised->assertDontSee('member@example.com');

        $live = $this->actingAs($this->admin())->get('admin/customers?anonymised=no&account=bogus');
        $live->assertSee('member@example.com');
        $live->assertSee('subscriber@example.com');
        $live->assertDontSee('anonymised.invalid');
        $this->assertNotNull($member->id);
    }

    public function testHtmxSearchReturnsTheTableOnlyAndPaginates(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $this->customer(sprintf('bulk%02d@example.com', $i));
        }

        $fragment = $this->actingAs($this->admin())
            ->withHeaders(['HX-Request' => 'true'])
            ->get('admin/customers?q=bulk');
        $fragment->assertOK();
        $this->assertStringNotContainsString('<html', (string) $fragment->response()->getBody());
        $fragment->assertSee('bulk26@example.com');
        $fragment->assertDontSee('bulk01@example.com');
        $fragment->assertSee('hx-target="#customers-table"');

        $second = $this->actingAs($this->admin())->get('admin/customers?q=bulk&page=2');
        $second->assertSee('bulk01@example.com');
        $second->assertDontSee('bulk26@example.com');
        $second->assertSee('<html');
    }

    public function testDetailShowsOnlyThisCustomersOrdersAndNoSecrets(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $mine  = $this->placeOrder([$this->makeVariant('MINE-1', 1990) => 2], ['email' => 'jana@example.com', 'userId' => (int) $user->id]);
        $other = $this->placeOrder([$this->makeVariant('OTHER-1', 500) => 1], ['email' => 'other@example.com']);
        $jana  = model(CustomerModel::class, false)->findByEmail('jana@example.com');
        $this->assertInstanceOf(Customer::class, $jana);
        (new CustomerService())->linkUser($user);
        (new CustomerService())->addAddress((int) $jana->id, [
            'type' => 'shipping', 'name' => 'Jana Doma', 'street' => 'Linden Street 2', 'city' => 'Hillview', 'zip' => '34567', 'country_code' => 'SK',
        ]);

        $result = $this->actingAs($this->admin())->get('admin/customers/' . $jana->id);

        $result->assertOK();
        $result->assertSee($mine->number);
        $result->assertDontSee($other->number);
        $result->assertSee('Linden Street 2');
        $result->assertSee(lang('Customers.admin.account.statuses.active'));
        $result->assertSee('2026-11-19'); // terms version of the order
        // The cards other domains add through the customers.admin.* slots.
        $result->assertSee('data-orders');
        $result->assertSee(lang('Orders.customer.summary', [1, format_money($mine->total_gross)]));
        $result->assertSee('data-invoices');
        $result->assertSee(lang('Invoices.customer.none'));
        $result->assertSee('data-returns');
        $result->assertSee(lang('Returns.customer.none'));
        $result->assertSee(url_to('admin-customer-export', $jana->id));
        $body = (string) $result->response()->getBody();
        $this->assertStringNotContainsString('$2y$', $body);
        $this->assertStringNotContainsString('password_hash', $body);

        // Audit link for superadmins only; admins can't anonymise.
        $result->assertDontSee('data-audit-link');
        $result->assertDontSee(url_to('admin-customer-anonymise-confirm', $jana->id));

        $super = $this->actingAs($this->userInGroup('superadmin'))->get('admin/customers/' . $jana->id);
        $super->assertSee('data-audit-link');
        $super->assertSee(url_to('admin-customer-anonymise-confirm', $jana->id));
    }

    public function testUnknownCustomerIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->admin())->get('admin/customers/999999');
    }

    public function testEditValidatesWithTheCustomerRules(): void
    {
        $customer = $this->customer('jana@example.com');
        $this->customer('taken@example.com');
        $admin = $this->admin();

        $this->actingAs($admin)->get('admin/customers/' . $customer->id . '/edit')->assertOK();

        $invalid = $this->postAs($admin, 'admin/customers/' . $customer->id, [
            'email'      => 'not-an-email',
            'company_id' => '1',
            'tax_id'     => '1',
            'vat_id'     => 'CZ!',
        ]);
        $invalid->assertOK();
        $invalid->assertSee(lang('Customers.validation.company_id'));
        $invalid->assertSee(lang('Customers.validation.tax_id'));
        $invalid->assertSee(lang('Customers.validation.vat_id'));
        $this->seeInDatabase('customers', ['id' => $customer->id, 'email' => 'jana@example.com', 'company_id' => null]);

        $taken = $this->postAs($admin, 'admin/customers/' . $customer->id, ['email' => 'Taken@Example.com']);
        $taken->assertSee(lang('Customers.validation.emailTaken'));
        $this->seeInDatabase('customers', ['id' => $customer->id, 'email' => 'jana@example.com']);

        $valid = $this->postAs($admin, 'admin/customers/' . $customer->id, [
            'email'        => ' Jana.Nova@Example.com ',
            'first_name'   => 'Jana',
            'last_name'    => 'Nová',
            'phone'        => '',
            'company_name' => 'Demo Ltd',
            'company_id'   => '12345678',
            'tax_id'       => '2020123456',
            'vat_id'       => 'SK2020123456',
        ]);
        $valid->assertRedirectTo(url_to('admin-customer-show', $customer->id));
        $this->seeInDatabase('customers', [
            'id'         => $customer->id,
            'email'      => 'jana.nova@example.com',
            'last_name'  => 'Nová',
            'company_id' => '12345678',
            'vat_id'     => 'SK2020123456',
            'phone'      => null,
        ]);

        // The audit log names the changed fields, never their values.
        $log = db_connect()->table('audit_logs')->where(['action' => 'customer.updated', 'subject_id' => $customer->id])->get()->getRowArray();
        $this->assertIsArray($log);
        $this->assertStringContainsString('company_id', (string) $log['changes']);
        $this->assertStringNotContainsString('12345678', (string) $log['changes']);
        $this->assertStringNotContainsString('jana.nova', (string) $log['changes']);
    }

    public function testExportDownloadsTheCustomersDataAndIsAudited(): void
    {
        $this->seedShop();
        $order    = $this->placeOrder([$this->makeVariant('EXP-1', 1990) => 1], ['email' => 'guest@example.com']);
        $customer = model(CustomerModel::class, false)->findByEmail('guest@example.com');
        $this->assertInstanceOf(Customer::class, $customer);

        $result = $this->actingAs($this->admin())->get('admin/customers/' . $customer->id . '/export');

        $result->assertOK();
        $this->assertStringStartsWith('application/json', $result->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment;', $result->response()->getHeaderLine('Content-Disposition'));
        $data = json_decode((string) $result->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($data['account']);
        $this->assertSame('guest@example.com', $data['customer']['email']);
        $this->assertSame([$order->number], array_column($data['orders'], 'number'));
        $this->seeInDatabase('audit_logs', ['action' => 'customer.exported', 'subject_type' => 'customer', 'subject_id' => $customer->id]);
    }

    public function testAnExportStartedFromAnotherSiteIsRefusedAndNotAudited(): void
    {
        $customer = $this->customer('jana@example.com');
        $admin    = $this->admin();
        $export   = 'admin/customers/' . $customer->id . '/export';

        $refused = $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->actingAs($admin)->get($export);

        $refused->assertStatus(403);
        $this->assertStringNotContainsString('jana@example.com', (string) $refused->response()->getBody());
        $this->dontSeeInDatabase('audit_logs', ['action' => 'customer.exported', 'subject_id' => $customer->id]);

        $this->withHeaders(['Sec-Fetch-Site' => 'same-origin'])->actingAs($admin)->get($export)->assertOK();
        $this->seeInDatabase('audit_logs', ['action' => 'customer.exported', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'user_id' => $admin->id]);
    }

    public function testOnlySuperadminsMayAnonymise(): void
    {
        $customer = $this->customer('jana@example.com');
        $admin    = $this->admin();

        $this->actingAs($admin)->get('admin/customers/' . $customer->id . '/anonymise')->assertRedirect();
        $this->postAs($admin, 'admin/customers/' . $customer->id . '/anonymise', ['reason' => 'Request by e-mail', 'confirm' => '1'])->assertRedirect();

        $this->seeInDatabase('customers', ['id' => $customer->id, 'email' => 'jana@example.com', 'anonymised_at' => null]);
    }

    public function testAnonymiseNeedsAReasonAndTheConfirmation(): void
    {
        $customer = $this->customer('jana@example.com');
        $super    = $this->userInGroup('superadmin');

        $form = $this->actingAs($super)->get('admin/customers/' . $customer->id . '/anonymise');
        $form->assertOK();
        $form->assertSee(lang('Customers.admin.anonymise.irreversible'));

        $result = $this->postAs($super, 'admin/customers/' . $customer->id . '/anonymise', ['reason' => 'short']);
        $result->assertOK();
        $result->assertSee(lang('Customers.admin.anonymise.confirmRequired'));
        $this->seeInDatabase('customers', ['id' => $customer->id, 'anonymised_at' => null]);
    }

    public function testAnonymiseErasesTheCustomerDeletesTheAccountAndKeepsOrders(): void
    {
        $this->seedShop();
        $user  = $this->makeCustomerUser('jana@example.com');
        $order = $this->placeOrder([$this->makeVariant('ANO-1', 1990) => 1], ['email' => 'jana@example.com', 'userId' => (int) $user->id]);
        $jana  = (new CustomerService())->linkUser($user);
        $this->assertInstanceOf(Customer::class, $jana);
        (new CustomerService())->updateDetails((int) $jana->id, ['company_id' => '12345678']);
        $super = $this->userInGroup('superadmin');

        $this->actingAs($super)->get('admin/customers/' . $jana->id . '/anonymise')->assertSee('data-deletes-account');

        $result = $this->postAs($super, 'admin/customers/' . $jana->id . '/anonymise', [
            'reason'  => 'Request by e-mail of 19 Nov 2026',
            'confirm' => '1',
        ]);

        $result->assertRedirectTo(url_to('admin-customer-show', $jana->id));
        $this->seeInDatabase('customers', ['id' => $jana->id, 'email' => 'anonymised-' . $jana->id . '@anonymised.invalid', 'company_id' => null, 'user_id' => null]);
        $this->dontSeeInDatabase('customers', ['id' => $jana->id, 'anonymised_at' => null]);
        $this->assertNull(model(UserModel::class, false)->withDeleted()->find($user->id));
        $this->seeInDatabase('orders', ['id' => $order->id, 'customer_id' => $jana->id, 'email' => 'jana@example.com']);
        $this->seeInDatabase('audit_logs', ['action' => 'customer.anonymised', 'subject_type' => 'customer', 'subject_id' => $jana->id, 'user_id' => $super->id]);
        $this->seeInDatabase('audit_logs', ['action' => 'user.deleted', 'subject_type' => 'user', 'subject_id' => $user->id, 'user_id' => $super->id]);

        // Read-only afterwards.
        $this->actingAs($super)->get('admin/customers/' . $jana->id . '/edit')->assertRedirectTo(url_to('admin-customer-show', $jana->id));
        $this->actingAs($super)->get('admin/customers/' . $jana->id . '/export')->assertRedirectTo(url_to('admin-customer-show', $jana->id));
        $this->actingAs($super)->get('admin/customers/' . $jana->id)->assertSee('data-anonymised');
    }

    public function testAnonymisingAStaffLinkedCustomerKeepsTheStaffAccount(): void
    {
        $staff = $this->makeCustomerUser('staff@example.com');
        $staff->addGroup('admin');
        $customer = $this->customer('staff@example.com', ['user_id' => (int) $staff->id]);
        $super    = $this->userInGroup('superadmin');

        $this->postAs($super, 'admin/customers/' . $customer->id . '/anonymise', ['reason' => 'Test of the staff case', 'confirm' => '1'])
            ->assertRedirectTo(url_to('admin-customer-show', $customer->id));

        $this->seeInDatabase('customers', ['id' => $customer->id, 'user_id' => null]);
        $this->assertNotNull(model(UserModel::class, false)->find($staff->id));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function customer(string $email, array $fields = []): Customer
    {
        $model = model(CustomerModel::class, false);
        $id    = $model->insert(['email' => $email, ...$fields, 'created_at' => Time::now()->toDateTimeString()]);
        $this->assertIsInt($id, implode(', ', $model->errors()));

        $customer = $model->find($id);
        $this->assertInstanceOf(Customer::class, $customer);

        return $customer;
    }
}
