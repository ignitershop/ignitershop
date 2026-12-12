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
use IgniterShop\Users\Libraries\AuthMailThrottle;
use Override;

/**
 * Shield's e-mail code login step, for staff only.
 *
 * Customers log in with their password alone; members of a staff group
 * (AuthGroups::STAFF_GROUPS) confirm the login with a six-digit code sent
 * to their e-mail. On top of Shield:
 *
 * - a new code is mailed only as often as AuthMailThrottle allows for
 *   the address, and only a mailed code replaces one that is still
 *   valid. Opening the code page or logging in again keeps the code;
 * - a code is valid for Auth::$email2FALifetime seconds after it is sent
 *   and for Auth::$email2FAMaxAttempts wrong tries, after which the user
 *   has to request a new one. The tries are counted per user, not per
 *   session, and only a mailed code starts the count over;
 * - Auth::$email2FAUserMaxAttempts wrong codes within
 *   Auth::$email2FAUserAttemptsWindow seconds, whichever codes they were
 *   for, end the pending login: the user has to log in with the password
 *   again.
 *
 * Logging in by id (loginById(), the development one-click login) does
 * not start login actions, so it never asks for a code.
 *
 * @internal
 */
final class StaffEmail2FA extends Email2FA implements ConditionalActionInterface
{
    public function appliesTo(User $user): bool
    {
        return $user->inGroup(...AuthGroups::STAFF_GROUPS);
    }

    /**
     * Asks where to send the code. Sending it is handle()'s job.
     */
    #[Override]
    public function show(): string
    {
        return $this->view(setting('Auth.views')['action_email_2fa'], ['user' => $this->pendingUser()]);
    }

    /**
     * Mails a new code, unless one was mailed to the address too recently;
     * then the current code stays and nothing is sent.
     *
     * @return RedirectResponse|string
     */
    #[Override]
    public function handle(IncomingRequest $request)
    {
        $user = $this->pendingUser();

        if ($request->getPost('email') !== $user->email) {
            return parent::handle($request);
        }

        if ($this->budgetUsed($user)) {
            return $this->endLogin($user, $request);
        }

        if (! (new AuthMailThrottle())->allow((string) $user->email)) {
            $identity = $this->identity($user);

            if ($identity instanceof UserIdentity && ! $this->expired($identity) && $this->mailed($user, $identity)) {
                return $this->view(setting('Auth.views')['action_email_2fa_verify']);
            }

            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.wait'));
        }

        $this->newCode($user);
        cache()->delete($this->attemptsKey($user));

        $response = parent::handle($request);
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            cache()->save($this->mailedKey($user), (int) $identity->id, (int) setting('Auth.email2FALifetime'));
        }

        return $response;
    }

    /**
     * Shield calls this when the password login starts. A code that is
     * still valid stays, so a code already mailed keeps working; a new
     * one is made only when there is none. handle() mails a new code.
     */
    #[Override]
    public function createIdentity(User $user): string
    {
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity && ! $this->expired($identity)) {
            return (string) $identity->secret;
        }

        return $this->newCode($user);
    }

    /**
     * Checks the code. An expired code, or too many wrong ones, send the
     * user back to request a new code; too many wrong codes in all end
     * the pending login.
     *
     * @return RedirectResponse|string
     */
    #[Override]
    public function verify(IncomingRequest $request)
    {
        $user = $this->pendingUser();

        if ($this->budgetUsed($user)) {
            return $this->endLogin($user, $request);
        }

        if ($this->attempts($user) >= (int) setting('Auth.email2FAMaxAttempts')) {
            return $this->discard($user);
        }

        $identity = $this->identity($user);

        if (! $identity instanceof UserIdentity || $this->expired($identity)) {
            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.expired'));
        }

        $token = $request->getPost('token');

        if (! is_string($token) || trim($token) === '') {
            session()->setFlashdata('error', lang('Auth.invalid2FAToken'));

            return $this->failedAttempt($user, $request) ?? $this->view(setting('Auth.views')['action_email_2fa_verify']);
        }

        $response = parent::verify($request);

        if ($this->authenticator()->isPending()) {
            return $this->failedAttempt($user, $request) ?? $response;
        }

        cache()->delete($this->attemptsKey($user));
        cache()->delete($this->budgetKey($user));

        // The session now carries a full login: give it a new id and CSRF token
        session()->regenerate(true);
        service('security')->generateHash();

        return $response;
    }

    /**
     * Counts a wrong code. Returns a redirect once the code, or the
     * user's tries in all, are used up.
     */
    private function failedAttempt(User $user, IncomingRequest $request): ?RedirectResponse
    {
        $budget = (int) cache($this->budgetKey($user)) + 1;
        cache()->save($this->budgetKey($user), $budget, (int) setting('Auth.email2FAUserAttemptsWindow'));

        if ($this->budgetUsed($user)) {
            return $this->endLogin($user, $request);
        }

        $attempts = $this->attempts($user) + 1;
        cache()->save($this->attemptsKey($user), $attempts, DAY);

        return $attempts < (int) setting('Auth.email2FAMaxAttempts') ? null : $this->discard($user);
    }

    /**
     * Throws the code away; the user has to request a new one.
     */
    private function discard(User $user): RedirectResponse
    {
        model(UserIdentityModel::class)->deleteIdentitiesByType($user, $this->getType());

        return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.tooManyAttempts'));
    }

    /**
     * Ends the pending login; the user has to log in with the password
     * again.
     */
    private function endLogin(User $user, IncomingRequest $request): RedirectResponse
    {
        log_message('warning', 'Staff 2FA: too many wrong codes for user {id} from {ip}, pending login ended', [
            'id' => $user->id,
            'ip' => $request->getIPAddress(),
        ]);

        model(UserIdentityModel::class)->deleteIdentitiesByType($user, $this->getType());
        $this->authenticator()->logout();

        return redirect()->route('login')->with('error', lang('Users.twoFactor.loginAgain'));
    }

    /**
     * A new code, valid for Auth::$email2FALifetime seconds.
     */
    private function newCode(User $user): string
    {
        $secret   = parent::createIdentity($user);
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            model(UserIdentityModel::class)->update($identity->id, [
                'expires' => Time::now()->addSeconds((int) setting('Auth.email2FALifetime'))->format('Y-m-d H:i:s'),
            ]);
        }

        return $secret;
    }

    /**
     * Whether this is the code last mailed to the user.
     */
    private function mailed(User $user, UserIdentity $identity): bool
    {
        return (int) cache($this->mailedKey($user)) === (int) $identity->id;
    }

    private function mailedKey(User $user): string
    {
        return 'staff-2fa-mailed-' . $user->id;
    }

    private function budgetUsed(User $user): bool
    {
        return (int) cache($this->budgetKey($user)) >= (int) setting('Auth.email2FAUserMaxAttempts');
    }

    private function attempts(User $user): int
    {
        return (int) cache($this->attemptsKey($user));
    }

    private function attemptsKey(User $user): string
    {
        return 'staff-2fa-attempts-' . $user->id;
    }

    private function budgetKey(User $user): string
    {
        return 'staff-2fa-failures-' . $user->id;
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
