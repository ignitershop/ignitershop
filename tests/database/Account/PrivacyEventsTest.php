<?php

declare(strict_types=1);

namespace Tests\Database\Account;

use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Services\AccountDeletion;
use IgniterShop\Account\Services\PersonalDataExport;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Testing\DatabaseTestCase;
use IgniterShop\Users\Models\UserModel;
use Tests\Support\Account\AccountFixtures;

/**
 * The GDPR services fire their events for any caller, not only the
 * admin screens.
 *
 * @internal
 */
final class PrivacyEventsTest extends DatabaseTestCase
{
    use AccountFixtures;

    /**
     * @var list<array{string, list<mixed>}>
     */
    private array $events = [];

    /**
     * @var array<string, callable(mixed...): void>
     */
    private array $listeners = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['customer.exported', 'customer.anonymised', 'account.deleted'] as $event) {
            $this->listeners[$event] = function (mixed ...$arguments) use ($event): void {
                $this->events[] = [$event, $arguments];
            };
            Events::on($event, $this->listeners[$event]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->listeners as $event => $listener) {
            Events::removeListener($event, $listener);
        }

        parent::tearDown();
    }

    public function testOnlyTheStaffExportFiresCustomerExported(): void
    {
        $customer = (new CustomerService())->findOrCreateForEmail('guest@example.com');
        $export   = new PersonalDataExport();

        $export->build(null, $customer);
        $this->assertSame([], $this->events);

        $data = $export->buildForStaff(null, $customer);

        $this->assertSame('guest@example.com', $data['customer']['email']);
        $this->assertSame([['customer.exported', [(int) $customer->id]]], $this->events);
        $this->seeInDatabase('audit_logs', ['action' => 'customer.exported', 'subject_type' => 'customer', 'subject_id' => $customer->id]);
    }

    public function testErasingAGuestCustomerFiresCustomerAnonymised(): void
    {
        $customer = (new CustomerService())->findOrCreateForEmail('guest@example.com');

        $accountDeleted = (new AccountDeletion())->eraseCustomer($customer, 'Request by e-mail');

        $this->assertFalse($accountDeleted);
        $this->assertSame([['customer.anonymised', [(int) $customer->id, 'Request by e-mail', false]]], $this->events);
        $this->dontSeeInDatabase('customers', ['id' => $customer->id, 'anonymised_at' => null]);
        $this->seeInDatabase('audit_logs', ['action' => 'customer.anonymised', 'subject_type' => 'customer', 'subject_id' => $customer->id]);
    }

    public function testErasingACustomerWithAnAccountDeletesItAndIsAudited(): void
    {
        (new CustomerService())->findOrCreateForEmail('jana@example.com');
        $user     = $this->makeCustomerUser('jana@example.com');
        $customer = (new CustomerService())->linkUser($user);
        $this->assertInstanceOf(Customer::class, $customer);

        $accountDeleted = (new AccountDeletion())->eraseCustomer($customer, 'Request by e-mail');

        $this->assertTrue($accountDeleted);
        $this->assertNull(model(UserModel::class, false)->withDeleted()->find($user->id));
        $this->assertSame([
            ['account.deleted', [(int) $user->id]],
            ['customer.anonymised', [(int) $customer->id, 'Request by e-mail', true]],
        ], $this->events);
        $this->seeInDatabase('audit_logs', ['action' => 'user.deleted', 'subject_type' => 'user', 'subject_id' => $user->id]);
    }

    public function testDeletingAnAccountErasesGuestCustomersOfItsEmail(): void
    {
        $service = new CustomerService();
        $service->findOrCreateForEmail('jana@example.com');
        $user    = $this->makeCustomerUser('jana@example.com');
        $account = $service->linkUser($user);
        $this->assertInstanceOf(Customer::class, $account);
        $guest = $service->findOrCreateGuestForEmail('jana@example.com');
        $other = $service->findOrCreateGuestForEmail('eva@example.com');

        (new AccountDeletion())->delete($user);

        $this->dontSeeInDatabase('customers', ['id' => $account->id, 'anonymised_at' => null]);
        $this->dontSeeInDatabase('customers', ['id' => $guest->id, 'anonymised_at' => null]);
        $this->seeInDatabase('customers', ['id' => $other->id, 'anonymised_at' => null]);
    }

    public function testAStaffLinkedCustomerKeepsTheAccount(): void
    {
        // A customer record linked before the account became staff (linkUser() no longer links staff)
        $existing = (new CustomerService())->findOrCreateForEmail('staff@example.com');
        $user     = $this->makeCustomerUser('staff@example.com');
        model(CustomerModel::class, false)->update($existing->id, ['user_id' => $user->id]);
        $user->addGroup('admin');
        $customer = (new CustomerService())->linkUser($user);
        $this->assertInstanceOf(Customer::class, $customer);

        $this->assertFalse((new AccountDeletion())->eraseCustomer($customer, 'Request by e-mail'));
        $this->assertInstanceOf(User::class, model(UserModel::class, false)->findById($user->id));
        $this->assertSame([['customer.anonymised', [(int) $customer->id, 'Request by e-mail', false]]], $this->events);
    }
}
