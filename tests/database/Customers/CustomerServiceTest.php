<?php

declare(strict_types=1);

namespace Tests\Database\Customers;

use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class CustomerServiceTest extends DatabaseTestCase
{
    private CustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CustomerService();
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testFindOrCreateCreatesGuestWithNormalisedEmail(): void
    {
        $customer = $this->service->findOrCreateForEmail('  Jana.Novakova@Example.COM ', [
            'first_name' => 'Jana',
            'last_name'  => 'Nováková',
            'company_id' => '',
            'email'      => 'ignored@example.com',
        ]);

        $this->assertSame('jana.novakova@example.com', $customer->email);
        $this->assertSame('Jana Nováková', $customer->getFullName());
        $this->assertNull($customer->company_id);
        $this->assertTrue($customer->isGuest());
        $this->assertFalse($customer->hasMarketingConsent());
    }

    public function testFindOrCreateReturnsExistingCustomerUnchanged(): void
    {
        $first  = $this->service->findOrCreateForEmail('jana@example.com', ['first_name' => 'Jana']);
        $second = $this->service->findOrCreateForEmail('JANA@example.com', ['first_name' => 'Mallory']);

        $this->assertSame($first->id, $second->id);
        $this->assertSame('Jana', $second->first_name);
        $this->seeNumRecords(1, 'customers', []);
    }

    public function testFindOrCreateIgnoresSoftDeletedCustomer(): void
    {
        $first = $this->service->findOrCreateForEmail('jana@example.com');
        model(CustomerModel::class, false)->delete($first->id);

        $second = $this->service->findOrCreateForEmail('jana@example.com');

        $this->assertNotSame($first->id, $second->id);
    }

    public function testFindOrCreateGuestNeverReturnsAnAccountsCustomer(): void
    {
        $this->service->findOrCreateForEmail('jana@example.com', ['first_name' => 'Jana']);
        $account = $this->service->linkUser($this->createUser('jana@example.com', true));
        $this->assertInstanceOf(Customer::class, $account);

        $guest = $this->service->findOrCreateGuestForEmail(' JANA@example.com ', ['first_name' => 'Mallory']);
        $again = $this->service->findOrCreateGuestForEmail('jana@example.com');

        $this->assertNotSame($account->id, $guest->id);
        $this->assertTrue($guest->isGuest());
        $this->assertSame('jana@example.com', $guest->email);
        $this->assertSame($guest->id, $again->id);
        $this->seeInDatabase('customers', ['id' => $account->id, 'first_name' => 'Jana']);
    }

    public function testAStaffEditKeepsAnEmailItSharesWithAnAccountsCustomer(): void
    {
        $this->service->findOrCreateForEmail('jana@example.com');
        $this->service->linkUser($this->createUser('jana@example.com', true));
        $guest = $this->service->findOrCreateGuestForEmail('jana@example.com');
        $other = $this->service->findOrCreateForEmail('eva@example.com');

        $updated = $this->service->updateDetails((int) $guest->id, ['email' => 'Jana@example.com', 'first_name' => 'Jana']);
        $this->assertSame('Jana', $updated->first_name);

        $this->expectException(CustomerException::class);
        $this->service->updateDetails((int) $other->id, ['email' => 'jana@example.com']);
    }

    public function testFindOrCreateRejectsInvalidData(): void
    {
        try {
            // A German VAT id starts with DE.
            $this->service->findOrCreateForEmail('not-an-email', ['vat_id' => '2020123456', 'billing_country_code' => 'DE']);
            $this->fail('Expected a CustomerException.');
        } catch (CustomerException $e) {
            $this->assertArrayHasKey('email', $e->getErrors());
            $this->assertArrayHasKey('vat_id', $e->getErrors());
        }

        $this->seeNumRecords(0, 'customers', []);
    }

    public function testTheBusinessIdsOfANewCustomerFollowTheBillingCountry(): void
    {
        $customer = $this->service->findOrCreateForEmail('firma@example.de', [
            'company_name'         => 'Beispiel GmbH',
            'company_id'           => 'HRB 12345',
            'vat_id'               => 'DE123456789',
            'billing_country_code' => 'DE',
        ]);

        $this->assertSame('DE123456789', $customer->vat_id);
        $this->assertSame('HRB 12345', $customer->company_id);
    }

    public function testAStaffEditChecksTheBusinessIdsInTheBillingCountry(): void
    {
        $customer = $this->service->findOrCreateForEmail('firma@example.cz');
        $this->assertNull($this->service->billingCountry((int) $customer->id));

        $this->service->addAddress((int) $customer->id, ['country_code' => 'CZ', 'zip' => '110 00'] + $this->address(CustomerAddress::TYPE_BILLING));
        $this->assertSame('CZ', $this->service->billingCountry((int) $customer->id));

        $this->assertSame('CZ27082440', $this->service->updateDetails((int) $customer->id, ['vat_id' => 'CZ27082440'])->vat_id);

        try {
            $this->service->updateDetails((int) $customer->id, ['vat_id' => 'DE123456789']);
            $this->fail('Expected a CustomerException.');
        } catch (CustomerException $e) {
            $this->assertSame(['vat_id' => lang('Customers.validation.vat_id_prefixed', ['CZ'])], $e->getErrors());
        }
    }

    public function testUpdateDetailsFiresCustomerUpdatedForAnyCaller(): void
    {
        $customer = $this->service->findOrCreateForEmail('jana@example.com', ['first_name' => 'Jana']);
        $events   = [];
        $listener = static function (int $customerId, array $before = [], array $after = []) use (&$events): void {
            $events[] = [$customerId, $before, $after];
        };
        Events::on('customer.updated', $listener);

        try {
            $this->service->updateDetails((int) $customer->id, ['first_name' => 'Janka', 'phone' => '+12025550123']);
        } finally {
            Events::removeListener('customer.updated', $listener);
        }

        $this->assertCount(1, $events);
        [$customerId, $before, $after] = $events[0];
        $this->assertSame((int) $customer->id, $customerId);
        $this->assertSame(CustomerService::EDITABLE_FIELDS, array_keys($before));
        $this->assertSame(['Jana', null], [$before['first_name'], $before['phone']]);
        $this->assertSame(['Janka', '+12025550123'], [$after['first_name'], $after['phone']]);

        // The audit log names the changed fields only.
        $log = $this->db->table('audit_logs')->where(['action' => 'customer.updated', 'subject_id' => $customer->id])->get()->getRowArray();
        $this->assertIsArray($log);
        $this->assertStringNotContainsString('Janka', (string) $log['changes']);
    }

    public function testLinkUserLinksGuestWithSameVerifiedEmail(): void
    {
        $guest = $this->service->findOrCreateForEmail('jana@example.com');
        $user  = $this->createUser('Jana@Example.com', true);

        $linked = $this->service->linkUser($user);

        $this->assertInstanceOf(Customer::class, $linked);
        $this->assertSame($guest->id, $linked->id);
        $this->assertSame((int) $user->id, $linked->user_id);
        $this->assertFalse($linked->isGuest());
    }

    public function testLinkUserIgnoresUnverifiedUser(): void
    {
        $this->service->findOrCreateForEmail('jana@example.com');
        $user = $this->createUser('jana@example.com', false);

        $this->assertNull($this->service->linkUser($user));
        $this->seeInDatabase('customers', ['email' => 'jana@example.com', 'user_id' => null]);
    }

    public function testLinkUserWithoutCustomerReturnsNull(): void
    {
        $user = $this->createUser('nobody@example.com', true);

        $this->assertNull($this->service->linkUser($user));
        $this->seeNumRecords(0, 'customers', []);
    }

    public function testLinkUserReturnsAlreadyLinkedCustomer(): void
    {
        $this->service->findOrCreateForEmail('jana@example.com');
        $user = $this->createUser('jana@example.com', true);

        $first  = $this->service->linkUser($user);
        $second = $this->service->linkUser($user);

        $this->assertInstanceOf(Customer::class, $first);
        $this->assertInstanceOf(Customer::class, $second);
        $this->assertSame($first->id, $second->id);
    }

    public function testDeletingUserKeepsCustomerAsGuest(): void
    {
        $this->service->findOrCreateForEmail('jana@example.com');
        $user = $this->createUser('jana@example.com', true);
        $this->service->linkUser($user);

        auth()->getProvider()->delete($user->id, true);

        $this->seeInDatabase('customers', ['email' => 'jana@example.com', 'user_id' => null]);
    }

    public function testFirstAddressOfTypeBecomesDefault(): void
    {
        $customer = $this->service->findOrCreateForEmail('jana@example.com');

        $billing  = $this->service->addAddress((int) $customer->id, $this->address(CustomerAddress::TYPE_BILLING));
        $shipping = $this->service->addAddress((int) $customer->id, $this->address(CustomerAddress::TYPE_SHIPPING));
        $second   = $this->service->addAddress((int) $customer->id, $this->address(CustomerAddress::TYPE_SHIPPING));

        $this->assertTrue($billing->is_default);
        $this->assertTrue($shipping->is_default);
        $this->assertFalse($second->is_default);
    }

    public function testAddingDefaultAddressReplacesPreviousDefaultOfSameType(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;
        $billing    = $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_BILLING));
        $first      = $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_SHIPPING));
        $second     = $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_SHIPPING) + ['is_default' => true]);

        $this->assertTrue($second->is_default);
        $this->seeInDatabase('customer_addresses', ['id' => $first->id, 'is_default' => 0]);
        $this->seeInDatabase('customer_addresses', ['id' => $billing->id, 'is_default' => 1]);
    }

    public function testSetAndUnsetDefaultAddress(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;
        $first      = $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_SHIPPING));
        $second     = $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_SHIPPING));

        $this->service->setDefaultAddress($customerId, (int) $second->id);

        $default = model(CustomerAddressModel::class, false)->findDefault($customerId, CustomerAddress::TYPE_SHIPPING);
        $this->assertInstanceOf(CustomerAddress::class, $default);
        $this->assertSame($second->id, $default->id);
        $this->seeInDatabase('customer_addresses', ['id' => $first->id, 'is_default' => 0]);

        $this->service->unsetDefaultAddress($customerId, CustomerAddress::TYPE_SHIPPING);

        $this->assertNotInstanceOf(CustomerAddress::class, model(CustomerAddressModel::class, false)->findDefault($customerId, CustomerAddress::TYPE_SHIPPING));
    }

    public function testCannotSetDefaultToAnotherCustomersAddress(): void
    {
        $jana    = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;
        $peter   = (int) $this->service->findOrCreateForEmail('peter@example.com')->id;
        $address = $this->service->addAddress($peter, $this->address(CustomerAddress::TYPE_BILLING));

        $this->expectException(CustomerException::class);

        $this->service->setDefaultAddress($jana, (int) $address->id);
    }

    public function testInvalidAddressIsRejected(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;

        try {
            $this->service->addAddress($customerId, ['zip' => '!', 'country_code' => 'SK'] + $this->address(CustomerAddress::TYPE_BILLING));
            $this->fail('Expected a CustomerException.');
        } catch (CustomerException $e) {
            $this->assertArrayHasKey('zip', $e->getErrors());
        }

        $this->seeNumRecords(0, 'customer_addresses', []);
    }

    public function testUnknownAddressTypeIsRejected(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;

        $this->expectException(CustomerException::class);

        $this->service->addAddress($customerId, ['type' => 'office'] + $this->address(CustomerAddress::TYPE_BILLING));
    }

    public function testMarketingConsentIsTimestampedAndCanBeWithdrawn(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;

        Time::setTestNow('2026-11-18 10:00:00');
        $customer = $this->service->recordMarketingConsent($customerId, true);
        $this->assertTrue($customer->hasMarketingConsent());
        $this->assertSame('2026-11-18 10:00:00', $customer->marketing_consent_at?->toDateTimeString());

        Time::setTestNow('2026-11-19 10:00:00');
        $customer = $this->service->recordMarketingConsent($customerId, true);
        $this->assertSame('2026-11-18 10:00:00', $customer->marketing_consent_at?->toDateTimeString());

        $customer = $this->service->recordMarketingConsent($customerId, false);
        $this->assertFalse($customer->hasMarketingConsent());
    }

    public function testAnonymiseKeepsRowButRemovesPersonalData(): void
    {
        $customer = $this->service->findOrCreateForEmail('jana@example.com', [
            'first_name'   => 'Jana',
            'last_name'    => 'Nováková',
            'phone'        => '+12025550123',
            'company_name' => 'Demo Ltd',
            'company_id'   => '12345678',
            'tax_id'       => '2020123456',
            'vat_id'       => 'SK2020123456',
        ]);
        $customerId = (int) $customer->id;
        $this->service->addAddress($customerId, $this->address(CustomerAddress::TYPE_BILLING));
        $this->service->recordMarketingConsent($customerId, true);
        $this->service->linkUser($this->createUser('jana@example.com', true));

        $anonymised = $this->service->anonymise($customerId);

        $this->assertSame($customerId, $anonymised->id);
        $this->assertTrue($anonymised->isAnonymised());
        $this->assertTrue($anonymised->isGuest());
        $this->assertFalse($anonymised->hasMarketingConsent());
        $this->assertSame(sprintf('anonymised-%d@anonymised.invalid', $customerId), $anonymised->email);

        foreach (['first_name', 'last_name', 'phone', 'company_name', 'company_id', 'tax_id', 'vat_id'] as $field) {
            $this->assertNull($anonymised->{$field}, $field);
        }

        $this->dontSeeInDatabase('customers', ['email' => 'jana@example.com']);
        $this->seeNumRecords(0, 'customer_addresses', ['customer_id' => $customerId]);
    }

    public function testAnonymisedCustomerIsNotReusedAndCannotBeChanged(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;
        $this->service->anonymise($customerId);

        $fresh = $this->service->findOrCreateForEmail('jana@example.com');
        $this->assertNotSame($customerId, $fresh->id);

        $this->expectException(CustomerException::class);

        $this->service->recordMarketingConsent($customerId, true);
    }

    public function testAnonymiseWorksOnSoftDeletedCustomerAndIsIdempotent(): void
    {
        $customerId = (int) $this->service->findOrCreateForEmail('jana@example.com')->id;
        model(CustomerModel::class, false)->delete($customerId);

        $first  = $this->service->anonymise($customerId);
        $second = $this->service->anonymise($customerId);

        $this->assertTrue($first->isAnonymised());
        $this->assertSame($first->anonymised_at?->toDateTimeString(), $second->anonymised_at?->toDateTimeString());
    }

    public function testAnonymiseUnknownCustomerThrows(): void
    {
        $this->expectException(CustomerException::class);

        $this->service->anonymise(999);
    }

    private function createUser(string $email, bool $active): User
    {
        $users = auth()->getProvider();
        $user  = new User([
            'email'    => $email,
            'password' => 'correct-horse-battery',
            'active'   => $active ? 1 : 0,
        ]);
        $users->save($user);

        $saved = $users->findById($users->getInsertID());
        $this->assertInstanceOf(User::class, $saved);

        return $saved;
    }

    /**
     * @return array<string, mixed>
     */
    private function address(string $type): array
    {
        return [
            'type'         => $type,
            'name'         => 'Jana Nováková',
            'street'       => 'Main Street 1',
            'city'         => 'Springfield',
            'zip'          => '12345',
            'country_code' => 'SK',
        ];
    }
}
