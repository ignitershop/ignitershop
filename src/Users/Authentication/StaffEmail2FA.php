<?php

declare(strict_types=1);

namespace IgniterShop\Users\Authentication;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Actions\ConditionalActionInterface;
use CodeIgniter\Shield\Authentication\Actions\Email2FA;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Exceptions\RuntimeException;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Config\AuthGroups;
use Override;

/**
 * Shield's e-mail code login step, for staff only.
 *
 * Customers log in with their password alone; members of a staff group
 * (AuthGroups::STAFF_GROUPS) confirm the login with a six-digit code sent
 * to their e-mail. Shield does not expire these codes, so this action
 * does: a code is valid for Auth::$email2FALifetime seconds after it is
 * sent and for Auth::$email2FAMaxAttempts wrong tries, after which the
 * user has to request a new one.
 *
 * Logging in by id (loginById(), the development one-click login) does
 * not start login actions, so it never asks for a code.
 *
 * @internal
 */
final class StaffEmail2FA extends Email2FA implements ConditionalActionInterface
{
    /**
     * Session key counting wrong codes for the pending login.
     */
    public const string ATTEMPTS_KEY = 'staff_2fa_attempts';

    public function appliesTo(User $user): bool
    {
        return $user->inGroup(...AuthGroups::STAFF_GROUPS);
    }

    /**
     * A new code: its lifetime and the count of wrong tries start over.
     */
    #[Override]
    public function createIdentity(User $user): string
    {
        $secret = parent::createIdentity($user);

        $this->restartLifetime($user);
        session()->remove(self::ATTEMPTS_KEY);

        return $secret;
    }

    /**
     * Sends the code. Its lifetime counts from the moment it is sent.
     *
     * @return RedirectResponse|string
     */
    #[Override]
    public function handle(IncomingRequest $request)
    {
        $this->restartLifetime($this->pendingUser());

        return parent::handle($request);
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
            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.expired'));
        }

        $token = $request->getPost('token');

        if (! is_string($token) || trim($token) === '') {
            session()->setFlashdata('error', lang('Auth.invalid2FAToken'));

            return $this->failedAttempt($user) ?? $this->view(setting('Auth.views')['action_email_2fa_verify']);
        }

        $response = parent::verify($request);

        if ($this->authenticator()->isPending()) {
            return $this->failedAttempt($user) ?? $response;
        }

        session()->remove(self::ATTEMPTS_KEY);

        return $response;
    }

    /**
     * Counts a wrong code. Returns a redirect once the code is used up.
     */
    private function failedAttempt(User $user): ?RedirectResponse
    {
        $attempts = (int) session(self::ATTEMPTS_KEY) + 1;

        if ($attempts < (int) setting('Auth.email2FAMaxAttempts')) {
            session()->set(self::ATTEMPTS_KEY, $attempts);

            return null;
        }

        model(UserIdentityModel::class)->deleteIdentitiesByType($user, $this->getType());
        session()->remove(self::ATTEMPTS_KEY);

        return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.tooManyAttempts'));
    }

    private function restartLifetime(User $user): void
    {
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            model(UserIdentityModel::class)->update($identity->id, [
                'expires' => Time::now()->addSeconds((int) setting('Auth.email2FALifetime'))->format('Y-m-d H:i:s'),
            ]);
        }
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
