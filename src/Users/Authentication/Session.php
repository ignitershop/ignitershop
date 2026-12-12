<?php

declare(strict_types=1);

namespace IgniterShop\Users\Authentication;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session as ShieldSession;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserModel;
use IgniterShop\Users\Models\RememberModel;
use Override;

/**
 * Shield's session authenticator without remember-me for staff, whose
 * sessions end when the password changes.
 *
 * A remembered device logs in without the login actions, which would let
 * staff skip their e-mailed 2FA code. Staff asking to be remembered get no
 * token (and lose any they still have); RememberModel refuses existing
 * staff tokens. Customers keep remember-me.
 *
 * A login stores a fingerprint of the user's password hash and pending
 * forced reset in the session. A session whose fingerprint no longer
 * matches is logged out on its next request, so a new password or a
 * forced reset ends every other session of that user. The request that
 * changed the password keeps its session with keepSession().
 *
 * @internal
 */
final class Session extends ShieldSession
{
    /**
     * Key of the fingerprint in the session's user info.
     */
    public const string CREDENTIALS_KEY = 'credentials';

    /**
     * The user id whose session was already checked in this request.
     */
    private int|string|null $checkedUserId = null;

    public function __construct(UserModel $provider)
    {
        parent::__construct($provider);

        $this->rememberModel = model(RememberModel::class);
    }

    #[Override]
    public function startLogin(User $user): void
    {
        parent::startLogin($user);

        $this->storeCredentials($user->id);
    }

    /**
     * Keeps the current session of the user logged in after their own
     * password change, which ends their other sessions.
     */
    public function keepSession(User $user): void
    {
        $info = parent::getSessionUserInfo();

        if (! isset($info['id']) || (string) $info['id'] !== (string) $user->id) {
            return;
        }

        $this->storeCredentials($user->id);
    }

    /**
     * The session's user info, emptied when the user's password or forced
     * reset changed since this session logged in.
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function getSessionUserInfo(): array
    {
        $info = parent::getSessionUserInfo();

        // Ids come as int or string depending on where they were read
        if (! isset($info['id']) || ($this->checkedUserId !== null && (string) $info['id'] === (string) $this->checkedUserId)) {
            return $info;
        }

        $stored = $info[self::CREDENTIALS_KEY] ?? null;

        if (! is_string($stored) || ! hash_equals($this->credentials($info['id']), $stored)) {
            $this->removeSessionUserInfo();

            return [];
        }

        $this->checkedUserId = $info['id'];

        return $info;
    }

    /**
     * Shield's login link puts the user in the session here, not through
     * startLogin(), when a login action (the staff e-mail code) follows.
     * The session then gets the same fingerprint as a password login, or
     * the next request would drop the pending login, and a new id unless
     * the session already held a valid pending login for this user.
     *
     * An expired staff login code left from an earlier login is removed
     * first, so it does not count as an open action.
     *
     * @param int|string|null $userId
     */
    #[Override]
    public function hasAction($userId = null): bool
    {
        if ($userId === null) {
            return parent::hasAction();
        }

        $this->userIdentityModel
            ->where('user_id', $userId)
            ->where('type', self::ID_TYPE_EMAIL_2FA)
            ->groupStart()
            ->where('expires <', Time::now()->format('Y-m-d H:i:s'))
            ->orWhere('expires')
            ->groupEnd()
            ->delete();

        // Checked first: a pending login whose fingerprint no longer matches
        // is dropped here, so it counts as not pending and gets a new id
        $before     = $this->getSessionUserInfo();
        $wasPending = isset($before['id'], $before['auth_action']) && (string) $before['id'] === (string) $userId;

        $checked             = $this->checkedUserId;
        $this->checkedUserId = $userId;

        $has  = parent::hasAction($userId);
        $info = parent::getSessionUserInfo();

        if ($has && isset($info['id']) && (string) $info['id'] === (string) $userId) {
            if (! $wasPending) {
                session()->regenerate(true);
            }

            $this->storeCredentials($userId);
        } else {
            $this->checkedUserId = $checked;
        }

        return $has;
    }

    /**
     * Drops a login that is waiting for its action (the e-mailed code)
     * and gives the session a new id. Unlike logout() it fires no
     * `logout` event, as the user never got logged in. The rest of this
     * request should only redirect.
     */
    public function endPendingLogin(): void
    {
        if (! $this->isPending()) {
            return;
        }

        $this->removeSessionUserInfo();
        session()->regenerate(true);
        service('security')->generateHash();
        $this->user          = null;
        $this->checkedUserId = null;
    }

    #[Override]
    protected function rememberUser(User $user): void
    {
        if (! RememberModel::mayRemember($user)) {
            $this->rememberModel->purgeRememberTokens($user);

            return;
        }

        parent::rememberUser($user);
    }

    private function storeCredentials(int|string|null $userId): void
    {
        if ($userId === null) {
            return;
        }

        // Set first: storing the key reads the session's user info again
        $this->checkedUserId = $userId;
        $this->setSessionUserKey(self::CREDENTIALS_KEY, $this->credentials($userId));
    }

    /**
     * Fingerprint of the user's password hash and pending forced reset.
     */
    private function credentials(int|string $userId): string
    {
        $identity = $this->userIdentityModel
            ->where('user_id', $userId)
            ->where('type', self::ID_TYPE_EMAIL_PASSWORD)
            ->first();

        $secret = $identity instanceof UserIdentity ? $identity->secret2 . '|' . ($identity->force_reset ? '1' : '0') : '';

        return hash('sha256', $secret);
    }
}
