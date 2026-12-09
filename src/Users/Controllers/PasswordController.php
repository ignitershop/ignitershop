<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Models\RememberModel;
use IgniterShop\Users\Services\PasswordService;

/**
 * Setting a new password after a forced reset: an invited staff member
 * who logged in with the invite link, or anyone a superadmin asked to
 * change their password. Shield's `force-reset` filter sends them here
 * (Auth::$redirects['force_reset']).
 *
 * Only users with a pending forced reset get the form, so a session left
 * open can't be used to change the password without knowing the old one.
 */
class PasswordController extends BaseController
{
    public function show(): RedirectResponse|string
    {
        $user = $this->userToReset();

        if (! $user instanceof User) {
            return redirect()->to($this->home());
        }

        return view(setting('Auth.views')['password_set'], ['user' => $user]);
    }

    public function update(): RedirectResponse
    {
        $user = $this->userToReset();

        if (! $user instanceof User) {
            return redirect()->to($this->home());
        }

        $rules = [
            'password' => [
                'label'  => 'Auth.password',
                'rules'  => ['required', Passwords::getMaxLengthRule(), 'strong_password[]'],
                'errors' => ['max_byte' => 'Auth.errorPasswordTooLongBytes'],
            ],
            'password_confirm' => [
                'label' => 'Auth.passwordConfirm',
                'rules' => 'required|matches[password]',
            ],
        ];

        $post = $this->request->getPost(['password', 'password_confirm']);

        if (! $this->validateData(is_array($post) ? $post : [], $rules)) {
            return redirect()->route('password-set')->with('errors', $this->validator->getErrors());
        }

        (new PasswordService())->set($user, (string) $post['password']);

        // As after a password change on the account page: remember-me cookies
        // and sessions on other devices stop working, this session stays
        // logged in with a new id.
        model(RememberModel::class, false)->purgeRememberTokens($user);
        $authenticator = auth('session')->getAuthenticator();

        if ($authenticator instanceof Session) {
            $authenticator->keepSession($user);
        }

        session()->regenerate(true);

        return redirect()->to($this->home())->with('message', lang('Users.password.saved'));
    }

    private function userToReset(): ?User
    {
        $user = auth()->user();

        return $user instanceof User && $user->requiresPasswordReset() ? $user : null;
    }

    private function home(): string
    {
        return auth()->user()?->can('admin.access') === true ? url_to('admin-dashboard') : config('Auth')->loginRedirect();
    }
}
