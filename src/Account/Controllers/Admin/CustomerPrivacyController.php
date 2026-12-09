<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Services\AccountDeletion;
use IgniterShop\Account\Services\PersonalDataExport;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Entities\Customer;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Orders\Services\CustomerOrders;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\StaffService;

/**
 * The GDPR actions staff take on a customer from the admin customer
 * detail: the data export and the erasure. They live here, next to the
 * export and the account deletion the customer uses themselves; the
 * buttons are added to the detail by AdminCustomerActions (slot
 * `customers.admin.actions`).
 */
class CustomerPrivacyController extends BaseController
{
    /**
     * Length of the reason recorded with an erasure.
     */
    public const int REASON_MIN_LENGTH = 10;

    public const int REASON_MAX_LENGTH = 500;

    /**
     * GET admin/customers/{id}/export: the same JSON document the customer
     * downloads from their account, built now and never stored.
     */
    public function export(string $id): RedirectResponse|ResponseInterface
    {
        $customer = $this->customer($id);

        if ($customer->isAnonymised()) {
            return $this->toDetail($customer)->with('error', lang('Customers.admin.anonymisedReadOnly'));
        }

        $export = new PersonalDataExport();
        $json   = json_encode(
            $export->buildForStaff($this->linkedUser($customer), $customer),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        return $this->response
            ->setContentType('application/json', 'UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="customer-' . $customer->id . '-' . Time::now()->format('Y-m-d') . '.json"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody($json);
    }

    /**
     * GET admin/customers/{id}/anonymise: the confirmation step.
     */
    public function confirmAnonymise(string $id): RedirectResponse|string
    {
        $customer = $this->customer($id);

        if (! $this->can('customers.anonymise')) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($customer->isAnonymised()) {
            return $this->toDetail($customer)->with('error', lang('Customers.admin.anonymisedReadOnly'));
        }

        return $this->anonymiseForm($customer);
    }

    /**
     * POST admin/customers/{id}/anonymise (reason, confirm)
     *
     * Irreversible. A customer with an ordinary (customer) account loses the
     * account as well, exactly as when they delete it themselves; a staff
     * account linked to a customer record is kept, only the link goes.
     * Orders and invoices keep their own snapshot for the statutory period.
     */
    public function anonymise(string $id): RedirectResponse|string
    {
        $customer = $this->customer($id);

        if (! $this->can('customers.anonymise')) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($customer->isAnonymised()) {
            return $this->toDetail($customer)->with('error', lang('Customers.admin.anonymisedReadOnly'));
        }

        $reason  = $this->request->getPost('reason');
        $confirm = $this->request->getPost('confirm');
        $input   = [
            'reason'  => is_string($reason) ? trim($reason) : '',
            'confirm' => is_string($confirm) ? $confirm : '',
        ];
        $rules = [
            'reason'  => ['label' => 'Customers.admin.anonymise.reason', 'rules' => 'required|string|min_length[' . self::REASON_MIN_LENGTH . ']|max_length[' . self::REASON_MAX_LENGTH . ']'],
            'confirm' => ['label' => 'Customers.admin.anonymise.confirm', 'rules' => 'required|in_list[1]', 'errors' => [
                'required' => 'Customers.admin.anonymise.confirmRequired',
                'in_list'  => 'Customers.admin.anonymise.confirmRequired',
            ]],
        ];

        if (! $this->validateData($input, $rules)) {
            return $this->anonymiseForm($customer, $input, $this->validator->getErrors());
        }

        (new AccountDeletion())->eraseCustomer($customer, $input['reason']);

        return $this->toDetail($customer)->with('message', lang('Customers.admin.anonymise.done'));
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $errors
     */
    private function anonymiseForm(Customer $customer, array $form = [], array $errors = []): string
    {
        $user = $this->linkedUser($customer);

        return view('IgniterShop\Account\Views\Admin\anonymise', [
            'customer'       => $customer,
            'form'           => ['reason' => $form['reason'] ?? ''],
            'errors'         => $errors,
            'deletesAccount' => $user instanceof User && ! StaffService::isStaff($user),
            'keepsAccount'   => $user instanceof User && StaffService::isStaff($user),
            'openOrders'     => (new CustomerOrders())->openCount((int) $customer->id),
        ]);
    }

    private function linkedUser(Customer $customer): ?User
    {
        if ($customer->user_id === null) {
            return null;
        }

        $user = model(UserModel::class, false)->findById($customer->user_id);

        return $user instanceof User ? $user : null;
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
