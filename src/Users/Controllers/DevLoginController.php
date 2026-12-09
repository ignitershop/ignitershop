<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Core\Controllers\BaseController;
use IgniterShop\Users\Models\UserModel;

/**
 * One-click login as a dev user, available only on the local development host.
 */
class DevLoginController extends BaseController
{
    public function login(int $id): RedirectResponse
    {
        if (! dev_login_enabled()) {
            throw PageNotFoundException::forPageNotFound();
        }

        // Only the seeded accounts on the development host, never an arbitrary user id.
        $user = array_find(
            model(UserModel::class)->findDevUsers(),
            static fn ($user): bool => (int) $user->id === $id,
        );

        if ($user === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        // Also ends a login waiting for its e-mailed code. loginById() starts
        // no login action, so staff get in without the code; an unconfirmed
        // code left from a password login would make it refuse.
        auth()->logout();
        model(UserIdentityModel::class)->deleteIdentitiesByType($user, Session::ID_TYPE_EMAIL_2FA);

        auth()->loginById($user->id);

        $redirect = $user->can('admin.access') ? url_to('admin-dashboard') : config('Auth')->loginRedirect();

        return redirect()->to($redirect)->with('message', lang('Users.devLogin.loggedInAs', [$user->username]));
    }
}
