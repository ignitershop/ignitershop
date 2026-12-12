<?php

declare(strict_types=1);

namespace IgniterShop\Users\Authentication;

use Closure;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Actions\ConditionalActionInterface;
use CodeIgniter\Shield\Authentication\Actions\Email2FA;
use CodeIgniter\Shield\Authentication\Authenticators\Session as ShieldSession;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Exceptions\RuntimeException;
use CodeIgniter\Shield\Models\DatabaseException as ShieldDatabaseException;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Config\AuthGroups;
use IgniterShop\Users\Libraries\StaffTwoFactorState;
use Override;

/**
 * Shield's e-mail code login step, for staff only.
 *
 * Customers log in with their password alone; members of a staff group
 * (AuthGroups::STAFF_GROUPS) confirm the login with a six-digit code sent
 * to their e-mail. On top of Shield, with the counters in the database
 * (StaffTwoFactorState):
 *
 * - a new code is mailed only as often as Auth::$email2FAMailCooldown and
 *   Auth::$email2FAMailDailyLimit allow for the user, and only a mailed
 *   code replaces one that is still valid. Opening the code page or
 *   logging in again keeps the code;
 * - only the code last mailed is accepted, for Auth::$email2FALifetime
 *   seconds and Auth::$email2FAMaxAttempts tries, after which the user
 *   has to request a new one. Only a mailed code starts the count over;
 * - Auth::$email2FAUserMaxAttempts tries in all, whichever codes they
 *   were for, end the pending login: the user has to log in with the
 *   password again. The count starts over after a right code, or
 *   Auth::$email2FAUserAttemptsWindow seconds after the last wrong one.
 *
 * Logging in by id (loginById(), the development one-click login) does
 * not start login actions, so it never asks for a code.
 *
 * @internal
 */
final class StaffEmail2FA extends Email2FA implements ConditionalActionInterface
{
    /**
     * Fired when the wrong codes in all end a pending login, with the
     * User and the client's IP address.
     */
    public const string LOCKED_EVENT = 'staff.twoFactorLocked';

    /**
     * Makes a six-digit code.
     *
     * @var Closure(): string
     */
    private readonly Closure $codes;

    /**
     * @param (Closure(): string)|null $codes Makes the codes; a random
     *                                        six-digit one by default
     */
    public function __construct(?Closure $codes = null)
    {
        helper('text');

        $this->codes = $codes ?? static fn (): string => random_string('nozero', 6);
    }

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
     * Mails a new code, unless one was mailed to the user too recently;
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

        if ($this->locked($user)) {
            return $this->endLogin($user, $request, false);
        }

        $state = new StaffTwoFactorState();

        if (! $state->reserveMail((int) $user->id, (int) setting('Auth.email2FAMailCooldown'), (int) setting('Auth.email2FAMailDailyLimit'))) {
            if ($this->mailedCode($user) instanceof UserIdentity) {
                return $this->view(setting('Auth.views')['action_email_2fa_verify']);
            }

            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.wait'));
        }

        // The new code replaces the current one only once it is mailed
        $code = $this->freshCode();

        if ($code === null || ! $this->mail($user, $code, $request) || ! $this->replaceCode($user, $code)) {
            log_message('error', 'Staff 2FA: the code mail to user {id} could not be sent', ['id' => $user->id]);

            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.notSent'));
        }

        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            $state->mailed((int) $user->id, (int) $identity->id);
        }

        return $this->view(setting('Auth.views')['action_email_2fa_verify']);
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
     * Checks the code. Each try is counted before the code is compared.
     * A code that was not mailed or has expired, or too many tries on it,
     * send the user back to request a new code; too many tries in all end
     * the pending login.
     *
     * @return RedirectResponse|string
     */
    #[Override]
    public function verify(IncomingRequest $request)
    {
        $user = $this->pendingUser();

        if ($this->locked($user)) {
            return $this->endLogin($user, $request, false);
        }

        $state = new StaffTwoFactorState();
        $tries = $state->takeCodeTry((int) $user->id, (int) setting('Auth.email2FAMaxAttempts'));

        if ($tries === null) {
            return $this->discard($user);
        }

        if (! $this->mailedCode($user) instanceof UserIdentity) {
            return redirect()->route('auth-action-show')->with('error', lang('Users.twoFactor.expired'));
        }

        $failures = $state->takeBudget((int) $user->id, (int) setting('Auth.email2FAUserMaxAttempts'), (int) setting('Auth.email2FAUserAttemptsWindow'));

        if ($failures === null) {
            return $this->endLogin($user, $request, false);
        }

        $token = $request->getPost('token');

        if (is_string($token) && trim($token) !== '') {
            $response = parent::verify($request);

            if (! $this->authenticator()->isPending()) {
                $state->succeeded((int) $user->id);

                // The session now carries a full login: give it a new id and CSRF token
                session()->regenerate(true);
                service('security')->generateHash();

                return $response;
            }
        } else {
            session()->setFlashdata('error', lang('Auth.invalid2FAToken'));
            $response = $this->view(setting('Auth.views')['action_email_2fa_verify']);
        }

        // takeBudget() raises the count with a guarded UPDATE, so only one
        // request can take the last try; it alone logs the lock
        if ($failures === (int) setting('Auth.email2FAUserMaxAttempts')) {
            return $this->endLogin($user, $request, true);
        }

        if ($failures > (int) setting('Auth.email2FAUserMaxAttempts')) {
            return $this->endLogin($user, $request, false);
        }

        if ($tries >= (int) setting('Auth.email2FAMaxAttempts')) {
            return $this->discard($user);
        }

        return $response;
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
     * again. $first: this request used up the tries, so it is logged.
     */
    private function endLogin(User $user, IncomingRequest $request, bool $first): RedirectResponse
    {
        if ($first) {
            log_message('warning', 'Staff 2FA: too many wrong codes for user {id} from {ip}, pending login ended', [
                'id' => $user->id,
                'ip' => $request->getIPAddress(),
            ]);
            Events::trigger(self::LOCKED_EVENT, $user, $request->getIPAddress());
        }

        model(UserIdentityModel::class)->deleteIdentitiesByType($user, $this->getType());

        $authenticator = $this->authenticator();

        if ($authenticator instanceof Session) {
            $authenticator->endPendingLogin();
        } else {
            $authenticator->logout();
        }

        return redirect()->route('login')->with('error', lang('Users.twoFactor.loginAgain'));
    }

    private function locked(User $user): bool
    {
        return (new StaffTwoFactorState())->locked(
            (int) $user->id,
            (int) setting('Auth.email2FAUserMaxAttempts'),
            (int) setting('Auth.email2FAUserAttemptsWindow'),
        );
    }

    /**
     * The user's code, if it is the one last mailed and still valid.
     */
    private function mailedCode(User $user): ?UserIdentity
    {
        $identity = $this->identity($user);

        if (! $identity instanceof UserIdentity || $this->expired($identity)) {
            return null;
        }

        return (new StaffTwoFactorState())->mailedIdentityId((int) $user->id) === (int) $identity->id ? $identity : null;
    }

    /**
     * Sends the code, as Shield's handle() does.
     */
    private function mail(User $user, string $code, IncomingRequest $request): bool
    {
        $email = service('email');
        $email->clear(true);
        $email->setMailType('html');
        $email->setFrom(setting('Email.fromEmail'), setting('Email.fromName') ?? '');
        $email->setTo($user->email);
        $email->setSubject(lang('Auth.email2FASubject'));
        $email->setMessage($this->view(
            setting('Auth.views')['action_email_2fa_email'],
            [
                'code'      => $code,
                'user'      => $user,
                'ipAddress' => $request->getIPAddress(),
                'userAgent' => (string) $request->getUserAgent(),
                'date'      => Time::now()->toDateTimeString(),
            ],
            ['debug' => false],
        ));

        $sent = $email->send(false) !== false;
        $email->clear();

        return $sent;
    }

    /**
     * A code no other login code has now (codes are unique per type), or
     * null after a few tries.
     */
    private function freshCode(): ?string
    {
        $identities = model(UserIdentityModel::class);

        for ($try = 0; $try < 5; $try++) {
            $code = ($this->codes)();

            if ($identities->where('type', $this->getType())->where('secret', $code)->countAllResults() === 0) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Replaces the user's code with $code, which was just mailed, in one
     * transaction: if another login took the same code meanwhile, the
     * current code stays and this returns false.
     */
    private function replaceCode(User $user, string $code): bool
    {
        $db    = db_connect(config('Auth')->DBGroup);
        $outer = $db->transDepth === 0;
        $db->transBegin();

        try {
            $this->newCode($user, static fn (): string => $code);
        } catch (DatabaseException|ShieldDatabaseException) {
            // A failed query (debug mode) or Shield's check of its result
            $db->transRollback();

            // The failed query marked the connection; later transactions in
            // this request must not inherit that
            if ($outer) {
                $db->resetTransStatus();
            }

            return false;
        }

        return $db->transCommit();
    }

    /**
     * Replaces the user's code with a new one, valid for
     * Auth::$email2FALifetime seconds.
     *
     * @param (Closure(): string)|null $codes the codes to try; $this->codes by default
     */
    private function newCode(User $user, ?Closure $codes = null): string
    {
        $identities = model(UserIdentityModel::class);
        $identities->deleteIdentitiesByType($user, $this->getType());

        $secret = $identities->createCodeIdentity(
            $user,
            ['type' => $this->getType(), 'name' => 'login', 'extra' => lang('Auth.need2FA')],
            $codes ?? $this->codes,
        );
        $identity = $this->identity($user);

        if ($identity instanceof UserIdentity) {
            model(UserIdentityModel::class)->update($identity->id, [
                'expires' => Time::now()->addSeconds((int) setting('Auth.email2FALifetime'))->format('Y-m-d H:i:s'),
            ]);
        }

        return $secret;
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

    private function authenticator(): ShieldSession
    {
        /** @var ShieldSession */
        return auth('session')->getAuthenticator();
    }
}
