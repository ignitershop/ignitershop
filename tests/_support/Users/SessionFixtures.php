<?php

declare(strict_types=1);

namespace Tests\Support\Users;

use CodeIgniter\Shield\Entities\User;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Models\UserModel;

/**
 * Several sessions of one user, as different browsers would hold them,
 * checked the way a new request checks its session.
 */
trait SessionFixtures
{
    protected function sessionAuthenticator(): Session
    {
        return new Session(model(UserModel::class, false));
    }

    /**
     * The session data of a fresh login of the user.
     *
     * @return array<string, mixed>
     */
    protected function sessionOf(User $user): array
    {
        $_SESSION = [];
        $this->sessionAuthenticator()->startLogin($user);

        return $_SESSION;
    }

    /**
     * Whether a new request carrying this session data is logged in.
     *
     * @param array<string, mixed> $session
     */
    protected function loggedInWith(array $session): bool
    {
        $_SESSION = $session;

        return $this->sessionAuthenticator()->loggedIn();
    }
}
