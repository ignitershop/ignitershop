<?php

declare(strict_types=1);

namespace IgniterShop\Users\Controllers;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Controllers\MagicLinkController as ShieldMagicLinkController;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Libraries\AuthMailThrottle;
use IgniterShop\Users\Libraries\StaffInviteMailer;
use Override;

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
 * Verifying a link is Shield's own, except for an account that was never
 * activated: the link proves the address, so it activates the account,
 * but whoever opened the link did not necessarily choose the password
 * given at registration. That password stops working and the user sets a
 * new one (a forced reset) before going on.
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
            model(UserIdentityModel::class)->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);

            return redirect()->route('login')->with('error', $user->getBanMessage() ?? lang('Auth.bannedUser'));
        }

        if ($user instanceof User && $this->awaitsActivation($user)) {
            $this->activateWithNewPassword($user);
        }

        return parent::verify();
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
     * An account never activated, with a pending activation code.
     */
    private function awaitsActivation(User $user): bool
    {
        return ! $user->isActivated()
            && model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_EMAIL_ACTIVATE) !== null;
    }

    /**
     * Activates the account and replaces its password with a random one
     * nobody knows, with a forced reset.
     */
    private function activateWithNewPassword(User $user): void
    {
        model(UserIdentityModel::class)->deleteIdentitiesByType($user, Session::ID_TYPE_EMAIL_ACTIVATE);

        $user->setPassword(bin2hex(random_bytes(32)));
        $this->provider->save($user);
        $user->activate();
        $user->forcePasswordReset();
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
