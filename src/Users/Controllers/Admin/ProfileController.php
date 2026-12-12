<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers\Admin;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\LoginModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Core\Libraries\ClientAddress;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Models\RememberModel;
use IgniterShop\Users\Services\PasswordService;
use IgniterShop\Users\Services\StaffService;

/**
 * admin/profile: the signed-in staff member's own account. Every staff
 * member has it (session and permission:admin.access guard admin*), no
 * further permission. It shows the sign-in e-mail and role, the latest
 * sign-ins, and changes the password: the current one is asked for, the new
 * one passes Shield's validators, and the other sessions end (as after the
 * forced reset). The e-mail is the login and stays read only.
 */
class ProfileController extends BaseController
{
    /**
     * Password changes one user may try per minute from one IP, as in the
     * customer account.
     */
    private const int ATTEMPTS_PER_MINUTE = 5;

    /**
     * Tries per hour for one user from any address, so a stolen session
     * cannot guess the password by rotating IPs.
     */
    private const int ATTEMPTS_PER_HOUR = 10;

    private const int LOGINS_SHOWN = 10;

    public function index(): string
    {
        $user = $this->user();

        return view('IgniterShop\Users\Views\Admin\Profile\index', [
            'email'  => (string) $user->email,
            'group'  => lang('Users.staff.groups.' . StaffService::groupOf($user)),
            'logins' => $this->logins($user),
        ]);
    }

    /**
     * POST admin/profile/password.
     */
    public function password(): RedirectResponse|ResponseInterface
    {
        $user = $this->user();
        $key  = 'staff-password-' . md5(ClientAddress::bucket($this->request->getIPAddress()) . '|' . $user->id);

        $throttler = service('throttler');

        if ($throttler->check($key, self::ATTEMPTS_PER_MINUTE, MINUTE) === false
            || $throttler->check('staff-password-user-' . $user->id, self::ATTEMPTS_PER_HOUR, HOUR) === false) {
            log_message('warning', 'Staff profile: password change throttled for user {id} from {ip}', ['id' => $user->id, 'ip' => $this->request->getIPAddress()]);

            return $this->response
                ->setStatusCode(ResponseInterface::HTTP_TOO_MANY_REQUESTS)
                ->setHeader('Retry-After', (string) max(1, $throttler->getTokenTime()))
                ->setBody(lang('Users.profile.tooManyRequests'));
        }

        $input = [];

        foreach (['current_password', 'password', 'password_confirm'] as $field) {
            $value         = $this->request->getPost($field);
            $input[$field] = is_string($value) ? $value : ''; // spaces are part of a password
        }

        $rules = [
            'current_password' => ['label' => 'Users.profile.currentPassword', 'rules' => 'required'],
            'password'         => [
                'label'  => 'Users.profile.newPassword',
                'rules'  => ['required', Passwords::getMaxLengthRule(), 'strong_password[]'],
                'errors' => ['max_byte' => 'Auth.errorPasswordTooLongBytes'],
            ],
            'password_confirm' => ['label' => 'Users.profile.confirmPassword', 'rules' => 'required|matches[password]'],
        ];

        if (! $this->validateData($input, $rules)) {
            return $this->back($this->validator->getErrors());
        }

        if (! $this->passwordMatches($user, $input['current_password'])) {
            log_message('warning', 'Staff profile: wrong current password for user {id} from {ip} (bucket {bucket})', ['id' => $user->id, 'ip' => $this->request->getIPAddress(), 'bucket' => ClientAddress::bucket($this->request->getIPAddress())]);

            return $this->back(['current_password' => lang('Users.profile.wrongCurrent')]);
        }

        if ($input['password'] === $input['current_password']) {
            return $this->back(['password' => lang('Users.profile.samePassword')]);
        }

        (new PasswordService())->change($user, $input['password']);

        // Remember-me cookies and sessions on other devices stop working;
        // this session stays logged in with a new id.
        model(RememberModel::class, false)->purgeRememberTokens($user);
        $authenticator = auth('session')->getAuthenticator();

        if ($authenticator instanceof Session) {
            $authenticator->keepSession($user);
        }

        session()->regenerate(true);

        return redirect()->route('admin-profile')->with('message', lang('Users.profile.passwordChanged'));
    }

    /**
     * The latest sign-in attempts: the user's own, and the failed ones
     * Shield stores without a user id (by the e-mail that was tried).
     *
     * @return list<object>
     */
    private function logins(User $user): array
    {
        return model(LoginModel::class, false)
            ->groupStart()
            ->where('user_id', $user->id)
            ->orGroupStart()
            ->where('user_id')
            ->where('id_type', Session::ID_TYPE_EMAIL_PASSWORD)
            ->where('identifier', (string) $user->email)
            ->groupEnd()
            ->groupEnd()
            ->orderBy('id', 'DESC')
            ->findAll(self::LOGINS_SHOWN);
    }

    private function user(): User
    {
        $user = auth()->user();

        // session and permission:admin.access already guard admin*
        assert($user instanceof User);

        return $user;
    }

    /**
     * Whether the password is the user's current one. Checks the
     * credentials only; it signs nobody in.
     */
    private function passwordMatches(User $user, string $password): bool
    {
        $email = (string) $user->getEmail();

        if ($email === '' || $password === '') {
            return false;
        }

        return auth('session')->getAuthenticator()->check(['email' => $email, 'password' => $password])->isOK();
    }

    /**
     * Back to the form with the errors; no password is kept as old input.
     *
     * @param array<string, string> $errors
     */
    private function back(array $errors): RedirectResponse
    {
        return redirect()->route('admin-profile')->with('errors', $errors);
    }
}
