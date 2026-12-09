<?php

declare(strict_types=1);

namespace IgniterShop\Account\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Account\Exceptions\AccountException;
use IgniterShop\Account\Services\AccountService;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Customers\Entities\Customer;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Shared by the account pages. The `session` filter (app Registrar, on
 * account*) guarantees a signed-in user; the customer record is created
 * and linked on first use.
 *
 * Account pages are private: never cached, never indexed.
 */
abstract class AccountBaseController extends BaseController
{
    /**
     * @var list<string>
     */
    protected $helpers = ['form', 'money'];

    protected AccountService $account;
    private ?Customer $customer = null;

    #[Override]
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->account = new AccountService();

        $response->setHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    protected function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw AccountException::forNoCustomer();
        }

        return $user;
    }

    protected function customer(): Customer
    {
        return $this->customer ??= $this->account->customerFor($this->user());
    }

    /**
     * Whether the password is the signed-in user's current one. Checks the
     * credentials only; it signs nobody in.
     */
    protected function passwordMatches(string $password): bool
    {
        $email = (string) $this->user()->getEmail();

        if ($email === '' || $password === '') {
            return false;
        }

        return auth('session')->getAuthenticator()->check(['email' => $email, 'password' => $password])->isOK();
    }

    /**
     * The submitted fields as trimmed strings; missing fields are ''.
     *
     * Passwords pass $trim = false: spaces are part of them.
     *
     * @param list<string> $fields
     *
     * @return array<string, string>
     */
    protected function postedFields(array $fields, bool $trim = true): array
    {
        $input = [];

        foreach ($fields as $field) {
            $value         = $this->request->getPost($field);
            $value         = is_scalar($value) ? (string) $value : '';
            $input[$field] = $trim ? trim($value) : $value;
        }

        return $input;
    }

    /**
     * Back to the form with the submitted input and the errors. Forms with a
     * password pass $keepInput = false: old input is stored in the session.
     *
     * @param array<string, string> $errors
     * @param list<int|string>      $params route parameters
     */
    protected function backWithErrors(string $route, array $errors, array $params = [], bool $keepInput = true): RedirectResponse
    {
        $redirect = redirect()->route($route, $params);

        if ($keepInput) {
            $redirect->withInput();
        }

        return $redirect->with('errors', $errors);
    }
}
