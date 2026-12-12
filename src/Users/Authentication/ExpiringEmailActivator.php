<?php

declare(strict_types=1);

namespace IgniterShop\Users\Authentication;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Actions\EmailActivator;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Exceptions\RuntimeException;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Libraries\ActivationAttempts;
use IgniterShop\Users\Libraries\AuthMailThrottle;
use Override;

/**
 * Shield's account activation by an e-mailed code, with limits Shield
 * does not have:
 *
 * - a code is valid for Auth::$emailActivateLifetime seconds;
 * - Auth::$emailActivateMaxAttempts wrong tries discard it, and the user
 *   has to request a new one. The tries are counted per user in the
 *   database (ActivationAttempts), not per session, and only a mailed code
 *   starts the count over, so logging in again or a code Shield creates
 *   without sending it gives no new tries;
 * - a new code is mailed only as often as AuthMailThrottle allows
 *   activation codes to the address. Otherwise the page is the same but
 *   no mail is sent and the current code stays.
 *
 * @internal
 */
final class ExpiringEmailActivator extends EmailActivator
{
    /**
     * Sends a new code, unless one was mailed to the address too recently.
     */
    #[Override]
    public function show(): string
    {
        $user = $this->pendingUser();

        if (! (new AuthMailThrottle())->allowActivationCode((string) $user->email)) {
            return $this->view(setting('Auth.views')['action_email_activate_show'], ['user' => $user]);
        }

        $page = parent::show();

        (new ActivationAttempts())->reset((int) $user->id);

        return $page;
    }

    /**
     * Every new code is valid for Auth::$emailActivateLifetime seconds.
     */
    #[Override]
    public function createIdentity(User $user): string
    {
        $secret   = parent::createIdentity($user);
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            model(UserIdentityModel::class)->update($identity->id, [
                'expires' => Time::now()->addSeconds((int) setting('Auth.emailActivateLifetime'))->format('Y-m-d H:i:s'),
            ]);
        }

        return $secret;
    }

    /**
     * Checks the code. An expired code, or too many wrong ones, send the
     * user back to request a new code.
     *
     * @return RedirectResponse|string
     */
    #[Override]
    public function verify(IncomingRequest $request)
    {
        $user     = $this->pendingUser();
        $identity = $this->identity($user);

        if (! $identity instanceof UserIdentity || $this->expired($identity)) {
            return redirect()->route('auth-action-show')->with('error', lang('Users.activation.expired'));
        }

        // The try is taken before the code is checked, so requests at once
        // cannot share the last one
        $max   = (int) setting('Auth.emailActivateMaxAttempts');
        $tries = (new ActivationAttempts())->take((int) $user->id, $max);

        if ($tries === null) {
            return $this->discard($user);
        }

        $token = $request->getVar('token');

        if (! is_string($token) || trim($token) === '') {
            session()->setFlashdata('error', lang('Auth.invalidActivateToken'));

            return $tries < $max ? $this->view(setting('Auth.views')['action_email_activate_show']) : $this->discard($user);
        }

        $response = parent::verify($request);

        if ($this->authenticator()->isPending()) {
            return $tries < $max ? $response : $this->discard($user);
        }

        (new ActivationAttempts())->reset((int) $user->id);

        return $response;
    }

    /**
     * Throws the code away; the user has to request a new one.
     */
    private function discard(User $user): RedirectResponse
    {
        model(UserIdentityModel::class)->deleteIdentitiesByType($user, $this->getType());

        return redirect()->route('auth-action-show')->with('error', lang('Users.activation.tooManyAttempts'));
    }

    private function expired(UserIdentity $identity): bool
    {
        return $identity->expires === null || Time::now()->isAfter($identity->expires);
    }

    private function identity(User $user): ?UserIdentity
    {
        return model(UserIdentityModel::class)->getIdentityByType($user, $this->getType());
    }

    private function pendingUser(): User
    {
        $user = $this->authenticator()->getPendingUser();

        if ($user === null) {
            throw new RuntimeException('Cannot get the pending login User.');
        }

        return $user;
    }

    private function authenticator(): Session
    {
        /** @var Session */
        return auth('session')->getAuthenticator();
    }
}
