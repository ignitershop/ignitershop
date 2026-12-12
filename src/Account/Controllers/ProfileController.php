<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Models\RememberModel;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Customers\Exceptions\CustomerException;
use IgniterShop\Customers\Libraries\BusinessIdFormats;
use IgniterShop\Customers\Models\CustomerModel;
use IgniterShop\Customers\Services\CustomerService;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Libraries\PasswordlessAccount;
use IgniterShop\Users\Libraries\PasswordSetNotice;
use IgniterShop\Users\Models\UserModel;
use IgniterShop\Users\Services\PasswordService;

/**
 * GET/POST account/profile: personal and company details, marketing
 * consent and the password. The e-mail is the login and is shown read
 * only; changing it needs a verification flow of its own (not built yet).
 */
class ProfileController extends AccountBaseController
{
    public const string PHONE_RULE = 'regex_match[/^\+?[0-9 ()\/-]{6,32}$/]';

    public function index(): string
    {
        $customer = $this->customer();

        return view('IgniterShop\Account\Views\Shop\profile', [
            'active'            => 'profile',
            'email'             => (string) $this->user()->getEmail(),
            'passwordless'      => PasswordlessAccount::is($this->user()),
            'mayChoosePassword' => PasswordlessAccount::recentlyProven($this->user()),
            'customer'          => $customer,
            'form'              => $this->formValues(),
            'examples'          => (new BusinessIdFormats())->examples($this->billingCountry()),
        ]);
    }

    /**
     * POST account/profile: the business ids are checked in the format of
     * the customer's billing country.
     */
    public function update(): RedirectResponse
    {
        $input           = $this->postedFields(AccountService::PROFILE_FIELDS);
        $input['vat_id'] = strtoupper($input['vat_id']);

        if (! $this->validateData([...$input, CustomerModel::COUNTRY_FIELD => $this->billingCountry()], $this->profileRules())) {
            return $this->backWithErrors('account-profile', $this->validator->getErrors());
        }

        try {
            $this->account->updateProfile($this->customer(), $input);
        } catch (CustomerException $e) {
            return $this->backWithErrors('account-profile', $e->getErrors());
        }

        return redirect()->route('account-profile')->with('message', lang('Account.profile.saved'));
    }

    /**
     * POST account/profile/consent: the ticked box records consent with
     * the current time; an unticked box withdraws it.
     */
    public function consent(): RedirectResponse
    {
        $granted = $this->request->getPost('marketing_consent') === '1';

        (new CustomerService())->recordMarketingConsent((int) $this->customer()->id, $granted);

        return redirect()->route('account-profile')
            ->with('message', lang($granted ? 'Account.consent.granted' : 'Account.consent.withdrawn'));
    }

    /**
     * POST account/profile/login-link: an account that has no password can
     * only choose one soon after a login link was used. Signs out and leads
     * to the login link form with the address filled in.
     */
    public function loginLink(): RedirectResponse
    {
        $email = (string) $this->user()->getEmail();

        auth()->logout();
        session()->regenerate(true);
        session()->setFlashdata('_ci_old_input', ['post' => ['email' => $email]]);

        return redirect()->route('magic-link');
    }

    /**
     * POST account/profile/password (rate limited): the current password,
     * then a new one that passes Shield's validators (composition, nothing
     * personal, dictionary, Have I Been Pwned).
     */
    public function password(): RedirectResponse
    {
        $user = $this->user();

        // An account made from a guest order has no password anyone knows: its first one needs no current password
        $passwordless = PasswordlessAccount::is($user);

        if ($passwordless && ! PasswordlessAccount::recentlyProven($user)) {
            return $this->backWithErrors('account-profile', ['password' => lang('Account.password.useLoginLink')], [], false);
        }

        $input = $this->postedFields(['current_password', 'password', 'password_confirm'], false);
        $rules = [
            'current_password' => ['label' => 'Account.password.current', 'rules' => $passwordless ? 'permit_empty' : 'required'],
            'password'         => [
                'label'  => 'Account.password.new',
                'rules'  => ['required', Passwords::getMaxLengthRule(), 'strong_password[]'],
                'errors' => ['max_byte' => 'Auth.errorPasswordTooLongBytes'],
            ],
            'password_confirm' => ['label' => 'Account.password.confirm', 'rules' => 'required|matches[password]'],
        ];

        if (! $this->validateData($input, $rules)) {
            return $this->backWithErrors('account-profile', $this->validator->getErrors(), [], false);
        }

        if (! $passwordless && ! $this->passwordMatches($input['current_password'])) {
            return $this->backWithErrors('account-profile', ['current_password' => lang('Account.password.wrongCurrent')], [], false);
        }

        if (! $passwordless && $input['password'] === $input['current_password']) {
            return $this->backWithErrors('account-profile', ['password' => lang('Account.password.same')], [], false);
        }

        $user->fill(['password' => $input['password']]);
        model(UserModel::class, false)->save($user);
        PasswordlessAccount::clear($user);
        Events::trigger(PasswordService::CHANGED_EVENT, $user);

        if ($passwordless) {
            (new PasswordSetNotice())->send($user);
        }

        // Remember-me cookies and sessions on other devices stop working;
        // this session stays logged in.
        model(RememberModel::class, false)->purgeRememberTokens($user);
        $authenticator = auth('session')->getAuthenticator();

        if ($authenticator instanceof Session) {
            $authenticator->keepSession($user);
        }

        session()->regenerate(true);

        return redirect()->route('account-profile')->with('message', lang('Account.password.changed'));
    }

    private function billingCountry(): ?string
    {
        return (new CustomerService())->billingCountry((int) $this->customer()->id);
    }

    /**
     * Values for the form: the old input after a failed submit, otherwise
     * the stored customer details.
     *
     * @return array<string, string>
     */
    private function formValues(): array
    {
        $customer = $this->customer();
        $values   = [];

        foreach (AccountService::PROFILE_FIELDS as $field) {
            $old            = old($field);
            $values[$field] = is_string($old) ? $old : (string) $customer->{$field};
        }

        return $values;
    }

    /**
     * @return array<string, array{label: string, rules: string}>
     */
    private function profileRules(): array
    {
        return [
            'first_name'   => ['label' => 'Customers.fields.first_name', 'rules' => 'required|max_length[100]'],
            'last_name'    => ['label' => 'Customers.fields.last_name', 'rules' => 'required|max_length[100]'],
            'phone'        => ['label' => 'Customers.fields.phone', 'rules' => 'permit_empty|' . self::PHONE_RULE],
            'company_name' => ['label' => 'Customers.fields.company_name', 'rules' => 'permit_empty|max_length[255]'],
            'company_id'   => ['label' => 'Customers.fields.company_id', 'rules' => 'permit_empty|valid_company_id[billing_country_code]'],
            'tax_id'       => ['label' => 'Customers.fields.tax_id', 'rules' => 'permit_empty|valid_tax_id[billing_country_code]'],
            'vat_id'       => ['label' => 'Customers.fields.vat_id', 'rules' => 'permit_empty|valid_vat_id[billing_country_code]'],
        ];
    }
}
