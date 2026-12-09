<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use IgniterShop\Checkout\Libraries\CheckoutCountries;
use IgniterShop\Customers\Entities\CustomerAddress;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Services\CustomerService;

/**
 * account/addresses: the customer's saved billing and shipping addresses.
 * Every address id is looked up within the signed-in customer; anyone
 * else's id is a 404.
 */
class AddressController extends AccountBaseController
{
    private const array FIELDS = ['type', 'name', 'company', 'street', 'city', 'zip', 'country_code', 'phone', 'is_default'];

    public function index(): string
    {
        $addresses = model(CustomerAddressModel::class, false)->forCustomer((int) $this->customer()->id);
        $byType    = array_fill_keys(CustomerAddress::TYPES, []);

        foreach ($addresses as $address) {
            $byType[$address->type][] = $address;
        }

        return view('IgniterShop\Account\Views\Shop\addresses\index', [
            'active'    => 'addresses',
            'addresses' => $byType,
        ]);
    }

    public function new(): string
    {
        $type = $this->request->getGet('type');

        return $this->form(null, [
            'type'         => in_array($type, CustomerAddress::TYPES, true) ? $type : CustomerAddress::TYPE_SHIPPING,
            'country_code' => (new CheckoutCountries())->default(),
        ]);
    }

    /**
     * POST account/addresses
     */
    public function create(): RedirectResponse
    {
        $input = $this->input();

        if (! $this->validateData($input, $this->rules(true))) {
            return $this->backWithErrors('account-address-new', $this->validator->getErrors());
        }

        try {
            (new CustomerService())->addAddress((int) $this->customer()->id, [
                ...$input,
                'is_default' => $input['is_default'] === '1',
            ]);
        } catch (CustomerException $e) {
            return $this->backWithErrors('account-address-new', $e->getErrors());
        }

        return redirect()->route('account-addresses')->with('message', lang('Account.addresses.saved'));
    }

    public function edit(int $id): string
    {
        return $this->form($this->address($id));
    }

    /**
     * POST account/addresses/{id}
     */
    public function update(int $id): RedirectResponse
    {
        $address = $this->address($id);
        $input   = $this->input();

        // The type of a saved address does not change.
        $input['type'] = $address->type;

        if (! $this->validateData($input, $this->rules(false))) {
            return $this->backWithErrors('account-address-edit', $this->validator->getErrors(), [$id]);
        }

        try {
            $this->account->updateAddress($this->customer(), $address, $input, $input['is_default'] === '1');
        } catch (CustomerException $e) {
            return $this->backWithErrors('account-address-edit', $e->getErrors(), [$id]);
        }

        return redirect()->route('account-addresses')->with('message', lang('Account.addresses.saved'));
    }

    /**
     * POST account/addresses/{id}/delete
     */
    public function delete(int $id): RedirectResponse
    {
        $this->account->deleteAddress($this->customer(), $this->address($id));

        return redirect()->route('account-addresses')->with('message', lang('Account.addresses.deleted'));
    }

    /**
     * POST account/addresses/{id}/default
     */
    public function makeDefault(int $id): RedirectResponse
    {
        $address = $this->address($id);

        (new CustomerService())->setDefaultAddress((int) $this->customer()->id, (int) $address->id);

        return redirect()->route('account-addresses')->with('message', lang('Account.addresses.defaultSet'));
    }

    /**
     * The signed-in customer's address, or a 404.
     */
    private function address(int $id): CustomerAddress
    {
        $address = $this->account->findAddress($this->customer(), $id);

        if (! $address instanceof CustomerAddress) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $address;
    }

    /**
     * @param array<string, string> $defaults
     */
    private function form(?CustomerAddress $address, array $defaults = []): string
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $stored = match (true) {
                $address === null       => $defaults[$field] ?? '',
                $field === 'is_default' => $address->is_default ? '1' : '',
                default                 => (string) $address->{$field},
            };
            $old            = old($field);
            $values[$field] = is_string($old) ? $old : $stored;
        }

        if ($address !== null) {
            $values['type'] = $address->type;
        }

        return view('IgniterShop\Account\Views\Shop\addresses\form', [
            'active'    => 'addresses',
            'address'   => $address,
            'form'      => $values,
            'countries' => (new CheckoutCountries())->options($this->request->getLocale(), [$values['country_code']]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function input(): array
    {
        $input                 = $this->postedFields(self::FIELDS);
        $input['country_code'] = strtoupper($input['country_code']);

        return $input;
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    private function rules(bool $new): array
    {
        $rules = [
            'name'         => ['label' => 'Customers.fields.name', 'rules' => 'required|max_length[255]'],
            'company'      => ['label' => 'Customers.fields.company', 'rules' => 'permit_empty|max_length[255]'],
            'street'       => ['label' => 'Customers.fields.street', 'rules' => 'required|max_length[255]'],
            'city'         => ['label' => 'Customers.fields.city', 'rules' => 'required|max_length[100]'],
            'zip'          => ['label' => 'Customers.fields.zip', 'rules' => 'required|valid_zip[country_code]'],
            'country_code' => ['label' => 'Customers.fields.country_code', 'rules' => 'required|valid_country_code'],
            'phone'        => ['label' => 'Customers.fields.phone', 'rules' => 'permit_empty|' . ProfileController::PHONE_RULE],
            'is_default'   => ['label' => 'Account.addresses.makeDefault', 'rules' => 'permit_empty|in_list[1]'],
        ];

        if ($new) {
            $rules['type'] = ['label' => 'Customers.fields.type', 'rules' => 'required|in_list[' . implode(',', CustomerAddress::TYPES) . ']'];
        }

        return $rules;
    }
}
