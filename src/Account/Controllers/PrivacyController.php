<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use IgniterShop\Account\Services\AccountDeletion;
use IgniterShop\Account\Services\PersonalDataExport;
use IgniterShop\Users\Services\StaffService;

/**
 * account/privacy: the GDPR rights the customer can exercise themselves,
 * a copy of their data and erasure of the account.
 */
class PrivacyController extends AccountBaseController
{
    public function index(): string
    {
        return view('IgniterShop\Account\Views\Shop\privacy', [
            'active'   => 'privacy',
            'customer' => $this->customer(),
            'isStaff'  => StaffService::isStaff($this->user()),
        ]);
    }

    /**
     * GET account/privacy/export: a JSON file, built now and sent as a
     * download. Nothing is stored on the server.
     */
    public function export(): ResponseInterface
    {
        $export = new PersonalDataExport($this->account);
        $json   = json_encode(
            $export->build($this->user(), $this->customer()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        return $this->response
            ->setContentType('application/json', 'UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $export->fileName() . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($json);
    }

    /**
     * GET account/privacy/delete: the confirmation step. Staff are sent
     * back: another administrator deactivates their account.
     */
    public function confirmDelete(): RedirectResponse|string
    {
        if (StaffService::isStaff($this->user())) {
            return $this->refuseStaff();
        }

        return view('IgniterShop\Account\Views\Shop\delete', [
            'active' => 'privacy',
            'email'  => (string) $this->user()->getEmail(),
        ]);
    }

    /**
     * POST account/privacy/delete (rate limited): needs the password and
     * the ticked confirmation. Anonymises the customer, deletes the user
     * and signs out; orders and invoices stay with their own snapshot.
     */
    public function delete(): RedirectResponse
    {
        if (StaffService::isStaff($this->user())) {
            return $this->refuseStaff();
        }

        $input = $this->postedFields(['password', 'confirm'], false);
        $rules = [
            'password' => ['label' => 'Auth.password', 'rules' => 'required'],
            'confirm'  => ['label' => 'Account.delete.confirm', 'rules' => 'required|in_list[1]', 'errors' => [
                'required' => 'Account.delete.confirmRequired',
                'in_list'  => 'Account.delete.confirmRequired',
            ]],
        ];

        if (! $this->validateData($input, $rules)) {
            return $this->backWithErrors('account-delete-confirm', $this->validator->getErrors(), [], false);
        }

        if (! $this->passwordMatches($input['password'])) {
            return $this->backWithErrors('account-delete-confirm', ['password' => lang('Account.password.wrongCurrent')], [], false);
        }

        $user = $this->user();

        (new AccountDeletion())->delete($user);
        auth()->logout();

        return redirect()->route('home')->with('message', lang('Account.delete.done'));
    }

    private function refuseStaff(): RedirectResponse
    {
        return redirect()->route('account-privacy')->with('error', lang('Account.delete.staff'));
    }
}
