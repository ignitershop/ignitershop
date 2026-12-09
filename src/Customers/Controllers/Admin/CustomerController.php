<?php

declare(strict_types=1);

namespace IgniterShop\Customers\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Customers\Config\Customers as CustomersConfig;
use IgniterShop\Customers\Contracts\CustomerListColumnsInterface;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Libraries\BusinessIdFormats;
use IgniterShop\Customers\Models\CustomerAddressModel;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;

/**
 * Admin screens of customers: the list with search and filters, the detail
 * (contact, addresses, account, consents) and editing the details.
 *
 * Customers is a base domain (Orders and Account build on it), so these
 * screens name no other domain. Other domains add their columns to the
 * list (Config\Customers::$listColumns) and their cards and buttons to the
 * detail (slots customers.admin.*, see IgniterShop\Core\Config\Slots):
 * orders, invoices, returns, the GDPR export and erasure.
 */
class CustomerController extends BaseController
{
    /**
     * Values of the yes/no list filters.
     *
     * @var list<string>
     */
    public const array FLAG_VALUES = ['yes', 'no'];

    /**
     * @var list<string>
     */
    protected $helpers = ['money'];

    /**
     * GET admin/customers?q=&account=&consent=&anonymised=&page=
     *
     * An htmx request from the search form or the pager gets the table only.
     */
    public function index(): string
    {
        $filters = [
            'q'          => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'account'    => $this->flagFilter('account'),
            'consent'    => $this->flagFilter('consent'),
            'anonymised' => $this->flagFilter('anonymised'),
        ];
        $perPage = config(CustomersConfig::class)->perPage;
        $page    = max(1, (int) $this->request->getGet('page'));
        $result  = model(CustomerModel::class, false)->search($filters, $page, $perPage);

        $data = [
            'customers' => $result['customers'],
            'columns'   => $this->listColumns($result['customers']),
            'total'     => $result['total'],
            'page'      => $page,
            'pageCount' => max(1, (int) ceil($result['total'] / $perPage)),
            'filters'   => $filters,
        ];

        if ($this->wantsFragment()) {
            return view('IgniterShop\Customers\Views\Admin\_table', $data);
        }

        return view('IgniterShop\Customers\Views\Admin\index', $data);
    }

    /**
     * GET admin/customers/{id}
     */
    public function show(string $id): string
    {
        $customer = $this->customer($id);
        $user     = $this->linkedUser($customer);

        return view('IgniterShop\Customers\Views\Admin\show', [
            'customer'    => $customer,
            'addresses'   => model(CustomerAddressModel::class, false)->forCustomer((int) $customer->id),
            'account'     => $user instanceof User ? $this->accountSummary($user) : null,
            'slotParams'  => ['customerId' => (int) $customer->id, 'userId' => $user instanceof User ? (int) $user->id : null],
            'canSeeAudit' => $this->can('audit.view'),
        ]);
    }

    /**
     * GET admin/customers/{id}/edit
     */
    public function edit(string $id): RedirectResponse|string
    {
        $customer = $this->customer($id);

        if ($customer->isAnonymised()) {
            return $this->toDetail($customer)->with('error', lang('Customers.admin.anonymisedReadOnly'));
        }

        $form = [];

        foreach (CustomerService::EDITABLE_FIELDS as $field) {
            $form[$field] = (string) ($customer->{$field} ?? '');
        }

        return $this->editForm($customer, $form);
    }

    /**
     * POST admin/customers/{id}: validated by the model rules (CustomerRules).
     */
    public function update(string $id): RedirectResponse|string
    {
        $customer = $this->customer($id);

        if ($customer->isAnonymised()) {
            return $this->toDetail($customer)->with('error', lang('Customers.admin.anonymisedReadOnly'));
        }

        $input = [];

        foreach (CustomerService::EDITABLE_FIELDS as $field) {
            $value         = $this->request->getPost($field);
            $input[$field] = is_string($value) ? $value : '';
        }

        try {
            (new CustomerService())->updateDetails((int) $customer->id, $input);
        } catch (CustomerException $e) {
            return $this->editForm($customer, $input, $e->getErrors());
        }

        return $this->toDetail($customer)->with('message', lang('Customers.admin.saved'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function editForm(Customer $customer, array $form, array $errors = []): string
    {
        return view('IgniterShop\Customers\Views\Admin\edit', [
            'customer' => $customer,
            'form'     => $form,
            'errors'   => $errors,
            'linked'   => $customer->user_id !== null,
            'examples' => (new BusinessIdFormats())->examples((new CustomerService())->billingCountry((int) $customer->id)),
        ]);
    }

    /**
     * The columns other domains add to the list, with their values for
     * the customers on this page.
     *
     * @param list<Customer> $customers
     *
     * @return list<array{label: string, class: string, values: array<int, string>}>
     */
    private function listColumns(array $customers): array
    {
        $columns = [];

        foreach (OrderedList::classes(config(CustomersConfig::class)->listColumns) as $class) {
            $provider = new $class();

            if (! $provider instanceof CustomerListColumnsInterface) {
                continue;
            }

            $values = $customers === [] ? [] : $provider->values($customers);

            foreach ($provider->headers() as $i => $header) {
                $column = ['label' => $header['label'], 'class' => $header['class'] ?? '', 'values' => []];

                foreach ($values as $customerId => $row) {
                    $column['values'][$customerId] = $row[$i] ?? '';
                }

                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * What the detail shows about the linked Shield account. Never the
     * password hash, tokens or any other secret.
     *
     * @return array{email: string, status: string, groups: list<string>, created_at: Time|null, last_active: Time|null, staff: bool}
     */
    private function accountSummary(User $user): array
    {
        $status = match (true) {
            $user->isBanned()      => 'banned',
            ! $user->isActivated() => 'inactive',
            default                => 'active',
        };

        return [
            'email'       => (string) $user->getEmail(),
            'status'      => $status,
            'groups'      => array_values($user->getGroups() ?? []),
            'created_at'  => $user->created_at instanceof Time ? $user->created_at : null,
            'last_active' => $user->last_active instanceof Time ? $user->last_active : null,
            'staff'       => StaffService::isStaff($user),
        ];
    }

    private function linkedUser(Customer $customer): ?User
    {
        if ($customer->user_id === null) {
            return null;
        }

        $user = model(UserModel::class, false)->findById($customer->user_id);

        return $user instanceof User ? $user : null;
    }

    private function flagFilter(string $key): string
    {
        $value = $this->request->getGet($key);

        return is_string($value) && in_array($value, self::FLAG_VALUES, true) ? $value : '';
    }

    private function can(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can($permission);
    }

    private function customer(string $id): Customer
    {
        $customer = model(CustomerModel::class, false)->find((int) $id);

        if (! $customer instanceof Customer) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $customer;
    }

    private function toDetail(Customer $customer): RedirectResponse
    {
        return redirect()->to(url_to('admin-customer-show', $customer->id));
    }
}
