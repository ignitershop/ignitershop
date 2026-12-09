<?php

declare(strict_types=1);

namespace Tests\Feature\Account;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\FeatureTestTrait;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Testing\DatabaseTestCase;
use Tests\Support\Account\AccountFixtures;

/**
 * account/addresses: list, add, edit, delete and the default per type.
 *
 * @internal
 */
final class AddressesTest extends DatabaseTestCase
{
    use AccountFixtures;
    use AuthenticationTesting;
    use FeatureTestTrait;

    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->logout();
        $this->setUpAccountServices();
        $user = $this->makeCustomerUser();
        $this->actingAs($user)->get('account')->assertOK();

        $customer = model(CustomerModel::class, false)->findByUserId((int) $user->id);
        $this->assertInstanceOf(Customer::class, $customer);
        $this->customerId = (int) $customer->id;
    }

    protected function tearDown(): void
    {
        $this->tearDownAccountServices();

        parent::tearDown();
    }

    public function testAddsAddressesAndTheFirstOfATypeIsTheDefault(): void
    {
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'Prvá'])))
            ->assertRedirectTo(url_to('account-addresses'));
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'Druhá', 'country_code' => 'cz', 'zip' => '110 00'])));

        $first  = $this->addressNamed('Prvá');
        $second = $this->addressNamed('Druhá');
        $this->assertTrue($first->is_default);
        $this->assertFalse($second->is_default);
        $this->assertSame('CZ', $second->country_code);

        // A new one ticked as default takes over.
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'Tretia', 'is_default' => '1'])));
        $this->assertTrue($this->addressNamed('Tretia')->is_default);
        $this->assertFalse($this->addressNamed('Prvá')->is_default);

        $list = $this->get('account/addresses');
        $list->assertOK();
        $list->assertSee('Druhá');
        $list->assertSee(lang('Account.addresses.default'));
    }

    public function testRefusesInvalidAddresses(): void
    {
        $cases = [
            ['type' => 'office'],
            ['name' => ''],
            ['zip' => '!'],
            ['country_code' => 'XX'],
            ['phone' => 'call me'],
        ];

        foreach ($cases as $case) {
            $this->post('account/addresses', $this->withCsrf($this->address($case)))
                ->assertRedirectTo(url_to('account-address-new'));

            $errors = session()->getFlashdata('errors');
            $this->assertIsArray($errors, (string) json_encode($case));
            $this->assertArrayHasKey((string) array_key_first($case), $errors);
        }

        $this->seeNumRecords(0, 'customer_addresses', ['customer_id' => $this->customerId]);
    }

    public function testEditsAnAddressButNotItsType(): void
    {
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'Stará'])));
        $address = $this->addressNamed('Stará');

        $this->get('account/addresses/' . $address->id . '/edit')->assertSee('Stará');

        $this->post('account/addresses/' . $address->id, $this->withCsrf($this->address([
            'name' => 'Nová',
            'type' => 'shipping',
            'city' => 'Riverside',
            'zip'  => '23456',
        ])))->assertRedirectTo(url_to('account-addresses'));

        $updated = $this->addressNamed('Nová');
        $this->assertSame($address->id, $updated->id);
        $this->assertSame('billing', $updated->type);
        $this->assertSame('Riverside', $updated->city);

        $this->post('account/addresses/' . $address->id, $this->withCsrf($this->address(['zip' => '!'])))
            ->assertRedirectTo(url_to('account-address-edit', $address->id));
        $this->assertSame('23456', $this->addressNamed('Nová')->zip);
    }

    public function testSetsTheDefault(): void
    {
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'A', 'type' => 'shipping'])));
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'B', 'type' => 'shipping'])));
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'C', 'type' => 'billing'])));

        $this->post('account/addresses/' . $this->addressNamed('B')->id . '/default', $this->withCsrf())
            ->assertRedirectTo(url_to('account-addresses'));

        $this->assertTrue($this->addressNamed('B')->is_default);
        $this->assertFalse($this->addressNamed('A')->is_default);
        // The billing default is a separate one.
        $this->assertTrue($this->addressNamed('C')->is_default);
    }

    public function testDeletingTheDefaultPromotesTheNextOne(): void
    {
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'A'])));
        $this->post('account/addresses', $this->withCsrf($this->address(['name' => 'B'])));
        $a = $this->addressNamed('A');

        $this->post('account/addresses/' . $a->id . '/delete', $this->withCsrf())
            ->assertRedirectTo(url_to('account-addresses'));

        $this->dontSeeInDatabase('customer_addresses', ['id' => $a->id]);
        $this->assertTrue($this->addressNamed('B')->is_default);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function address(array $overrides = []): array
    {
        return [...[
            'type'         => 'billing',
            'name'         => 'Jana Nováková',
            'street'       => 'Main Street 1',
            'city'         => 'Springfield',
            'zip'          => '12345',
            'country_code' => 'SK',
        ], ...$overrides];
    }

    private function addressNamed(string $name): CustomerAddress
    {
        $address = model(CustomerAddressModel::class, false)
            ->where('customer_id', $this->customerId)
            ->where('name', $name)
            ->first();
        $this->assertInstanceOf(CustomerAddress::class, $address, $name);

        return $address;
    }
}
