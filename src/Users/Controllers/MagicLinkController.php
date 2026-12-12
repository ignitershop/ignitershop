<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Controllers\MagicLinkController as ShieldMagicLinkController;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\LoginModel;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Libraries\AuthMailThrottle;
use IgniterShop\Users\Libraries\PasswordlessAccount;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use IgniterShop\Users\Models\RememberModel;
use Override;
use RuntimeException;

/**
 * Shield's magic-link login, with these changes to requesting a link:
 *
 * - Known and unknown e-mail addresses get the same answer ("if an account
 *   exists, we have sent a link"), so the form cannot be used to find out
 *   who has an account. A mail that cannot be sent is logged, not shown.
 * - A pending staff invite (a magic-link token named
 *   StaffInviteMailer::IDENTITY_NAME) is left alone: no new link is sent
 *   while it is valid, so a visitor who types an invitee's address cannot
 *   cancel the invite. The invitee logs in with the invite link.
 * - A banned user gets no link, and a link that reached them earlier does
 *   not log them in.
 * - One address gets at most as many links as AuthMailThrottle allows,
 *   however many IPs ask for them. The answer stays the same.
 *
 * Verifying a link is Shield's own, except that:
 *
 * - a link for an account not yet activated activates it, as the link
 *   proves the address, and the user sets a password (a forced reset)
 *   before going on;
 * - a banned user's link is used up without logging in.
 */
class MagicLinkController extends ShieldMagicLinkController
{
    /**
     * @return RedirectResponse|string
     */
    #[Override]
    public function loginAction()
    {
        if (! (bool) setting('Auth.allowMagicLinkLogins')) {
            return redirect()->route('login')->with('error', lang('Auth.magicLinkDisabled'));
        }

        $post = $this->request->getPost(['email']);

        if (! $this->validateData(is_array($post) ? $post : [], $this->getValidationRules(), [], config('Auth')->DBGroup)) {
            return redirect()->route('magic-link')->with('errors', $this->validator->getErrors());
        }

        $user = $this->provider->findByCredentials(['email' => (string) $post['email']]);

        if (
            $user instanceof User
            && ! $user->isBanned()
            && ! $this->hasPendingInvite($user)
            && (new AuthMailThrottle())->allow((string) $user->email)
        ) {
            $this->sendLink($user);
        }

        return $this->displayMessage();
    }

    #[Override]
    public function verify(): RedirectResponse
    {
        $user = $this->linkedUser();

        if ($user instanceof User && $user->isBanned()) {
            return $this->refuseBanned($user);
        }

        // Someone is signed in: only their own link goes on. Any other link is left unused and the
        // session untouched, so a link sent by a third party cannot swap the account under them.
        if (auth()->loggedIn() && (! $user instanceof User || (int) $user->id !== (int) auth()->id())) {
            return redirect()->route('account')->with('error', lang('Users.magicLink.signedInAsAnother'));
        }

        if ($user instanceof User && auth()->loggedIn()) {
            auth()->logout();
            session()->regenerate(true);
        }

        if ($user instanceof User && ! $user->isActivated()) {
            $this->activateWithNewPassword($user);

            // A fresh login: nothing pending from earlier in this browser
            // carries over into it
            session()->remove(setting('Auth.sessionConfig')['field']);
            session()->regenerate(true);
        }

        $signedIn = auth()->loggedIn();
        $response = parent::verify();

        // A link that was used proves the address: a passwordless account may choose its first
        // password now. Only when nobody was signed in, and the link's own user is now.
        if (! $signedIn && $user instanceof User && auth()->loggedIn() && (int) auth()->id() === (int) $user->id) {
            PasswordlessAccount::addressProven($user);
        }

        return $response;
    }

    /**
     * The user the link in this request logs in, when Shield's verify()
     * would accept the link.
     */
    private function linkedUser(): ?User
    {
        $token = $this->request->getGet('token');

        if (
            ! (bool) setting('Auth.allowMagicLinkLogins')
            || ! is_string($token)
            || $token === ''
            || ! $this->request instanceof IncomingRequest
            || $this->request->getUserAgent()->isRobot()
        ) {
            return null;
        }

        $identity = model(UserIdentityModel::class)->getIdentityBySecret(Session::ID_TYPE_MAGIC_LINK, $token);

        if ($identity === null || ! $identity->expires instanceof Time || Time::now()->isAfter($identity->expires)) {
            return null;
        }

        $user = $this->provider->findById($identity->user_id);

        return $user instanceof User ? $user : null;
    }

    /**
     * Uses up the link without logging in, as a password login of a banned
     * user fails.
     */
    private function refuseBanned(User $user): RedirectResponse
    {
        model(UserIdentityModel::class)->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);

        $request = $this->request;
        model(LoginModel::class)->recordLoginAttempt(
            Session::ID_TYPE_MAGIC_LINK,
            (string) $request->getGet('token'),
            false,
            $request->getIPAddress(),
            $request instanceof IncomingRequest ? (string) $request->getUserAgent() : '',
            $user->id,
        );
        Events::trigger('failedLogin', ['email' => (string) $user->email]);

        return redirect()->route('login')->with('error', $user->getBanMessage() ?? lang('Auth.bannedUser'));
    }

    /**
     * Activates the account and asks the user to set a password: the
     * password stored so far is replaced with a random one, with a forced
     * reset, and remember-me tokens of the account are deleted.
     */
    private function activateWithNewPassword(User $user): void
    {
        $db = db_connect(config('Auth')->DBGroup);
        $db->transStart();

        model(UserIdentityModel::class)->deleteIdentitiesByType($user, Session::ID_TYPE_EMAIL_ACTIVATE);
        model(RememberModel::class, false)->purgeRememberTokens($user);

        $user->setPassword(bin2hex(random_bytes(32)));
        $this->provider->save($user);
        $user->activate();
        $user->forcePasswordReset();

        $db->transComplete();

        if (! $db->transStatus()) {
            throw new RuntimeException('The account could not be activated.');
        }
    }

    private function hasPendingInvite(User $user): bool
    {
        $identities = model(UserIdentityModel::class)->getIdentitiesByTypes($user, [Session::ID_TYPE_MAGIC_LINK]);

        foreach ($identities as $identity) {
            if ($identity->name === StaffInviteMailer::IDENTITY_NAME && $identity->expires instanceof Time && Time::now()->isBefore($identity->expires)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A new one-time login link replaces any earlier one (an expired invite included).
     */
    private function sendLink(User $user): void
    {
        $identities = model(UserIdentityModel::class);
        $identities->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);

        helper('text');
        $token = random_string('crypto', 20);

        $identities->insert([
            'user_id' => $user->id,
            'type'    => Session::ID_TYPE_MAGIC_LINK,
            'secret'  => $token,
            'expires' => Time::now()->addSeconds((int) setting('Auth.magicLinkLifetime')),
        ]);

        $request = $this->request;
        $email   = service('email');
        $email->clear();
        $email->setTo((string) $user->email);
        $email->setSubject(lang('Auth.magicLinkSubject'));
        $email->setMessage($this->view(setting('Auth.views')['magic-link-email'], [
            'token'     => $token,
            'user'      => $user,
            'ipAddress' => $request instanceof IncomingRequest ? $request->getIPAddress() : '',
            'userAgent' => $request instanceof IncomingRequest ? (string) $request->getUserAgent() : '',
            'date'      => Time::now()->toDateTimeString(),
        ], ['debug' => false]));

        if (! $email->send(false)) {
            log_message('error', 'Magic link for user {id} was not sent. {debug}', [
                'id'    => $user->id,
                'debug' => $email->printDebugger(['headers']),
            ]);
        }
    }
}
