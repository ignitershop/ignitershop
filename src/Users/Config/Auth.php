<?php

declare(strict_types=1);

namespace IgniterShop\Users\Config;

use CodeIgniter\Shield\Authentication\Authenticators\AccessTokens;
use CodeIgniter\Shield\Authentication\Authenticators\HmacSha256;
use CodeIgniter\Shield\Authentication\Passwords\CompositionValidator;
use CodeIgniter\Shield\Authentication\Passwords\DictionaryValidator;
use CodeIgniter\Shield\Authentication\Passwords\NothingPersonalValidator;
use CodeIgniter\Shield\Authentication\Passwords\PwnedValidator;
use CodeIgniter\Shield\Config\Auth as ShieldAuth;
use IgniterShop\Users\Authentication\ExpiringEmailActivator;
use IgniterShop\Users\Authentication\Session;
use IgniterShop\Users\Authentication\StaffEmail2FA;
use IgniterShop\Users\Models\UserModel;
use Override;

/**
 * Shield settings. Only the values that differ from Shield's defaults
 * are listed here.
 */
class Auth extends ShieldAuth
{
    /**
     * Shield's authenticators, with a session authenticator that never
     * remembers staff (a remembered device would skip their 2FA code) and
     * that ends a user's other sessions when their password changes or a
     * reset is forced.
     */
    public array $authenticators = [
        'tokens'  => AccessTokens::class,
        'session' => Session::class,
        'hmac'    => HmacSha256::class,
    ];

    /**
     * New accounts confirm their e-mail address with a code before they
     * can log in; the code expires and allows a few wrong tries
     * (ExpiringEmailActivator).
     * Staff confirm every password or magic-link login with a code sent
     * to their e-mail; customers do not (StaffEmail2FA::appliesTo()).
     */
    public array $actions = [
        'register' => ExpiringEmailActivator::class,
        'login'    => StaffEmail2FA::class,
    ];

    /**
     * Seconds an e-mailed login code is valid after it is sent.
     */
    public int $email2FALifetime = 10 * MINUTE;

    /**
     * Wrong codes allowed before the code is discarded.
     */
    public int $email2FAMaxAttempts = 5;

    /**
     * Tries a staff member has in all, across codes, before the pending
     * login ends and the password is asked again (StaffEmail2FA).
     */
    public int $email2FAUserMaxAttempts = 15;

    /**
     * Seconds after the last wrong code that the count above starts over;
     * a right code starts it over at once.
     */
    public int $email2FAUserAttemptsWindow = HOUR;

    /**
     * Seconds after a login code is mailed to a staff member before
     * another one is sent. Counted per user, apart from AuthMailThrottle.
     */
    public int $email2FAMailCooldown = MINUTE;

    /**
     * Login codes mailed to one staff member a day at most.
     */
    public int $email2FAMailDailyLimit = 20;

    /**
     * Seconds an account activation code is valid after it is created.
     */
    public int $emailActivateLifetime = 30 * MINUTE;

    /**
     * Wrong activation codes allowed before the code is discarded.
     */
    public int $emailActivateMaxAttempts = 5;

    /**
     * Seconds after a login link is mailed to an address before another
     * one is sent to it (AuthMailThrottle).
     */
    public int $authMailCooldown = 2 * MINUTE;

    /**
     * Login links mailed to one address a day at most.
     */
    public int $authMailDailyLimit = 10;

    /**
     * Seconds after an account activation code is mailed to an address
     * before another one is sent to it. Counted apart from login links
     * (AuthMailThrottle).
     */
    public int $activationMailCooldown = 2 * MINUTE;

    /**
     * Account activation codes mailed to one address a day at most.
     */
    public int $activationMailDailyLimit = 10;

    /**
     * Days an account that was never activated is kept after registering;
     * `users:prune-inactive` deletes older ones, which frees their e-mail.
     * Null or 0 turns the pruning off.
     */
    public ?int $inactiveAccountDays = 7;

    /**
     * Seconds the link in a staff invite e-mail is valid.
     */
    public int $staffInviteLifetime = 3 * DAY;

    /**
     * Queue the staff invite e-mails are pushed to. Run `php spark queue:work emails`.
     */
    public string $mailQueue = 'emails';

    /**
     * Storefront-styled views. Shield's own layout loads Bootstrap from a
     * CDN, which the shop's CSP does not allow.
     *
     * @var array<string, string>
     */
    public array $views = [
        'login'                       => 'IgniterShop\Users\Views\Shop\Auth\login',
        'register'                    => 'IgniterShop\Users\Views\Shop\Auth\register',
        'layout'                      => 'IgniterShop\Users\Views\Shop\Auth\layout',
        'action_email_2fa'            => 'IgniterShop\Users\Views\Shop\Auth\email_2fa_show',
        'action_email_2fa_verify'     => 'IgniterShop\Users\Views\Shop\Auth\email_2fa_verify',
        'action_email_2fa_email'      => 'IgniterShop\Users\Views\Email\email_2fa_email',
        'action_email_activate_show'  => 'IgniterShop\Users\Views\Shop\Auth\email_activate_show',
        'action_email_activate_email' => 'IgniterShop\Users\Views\Email\email_activate_email',
        'magic-link-login'            => 'IgniterShop\Users\Views\Shop\Auth\magic_link_form',
        'magic-link-message'          => 'IgniterShop\Users\Views\Shop\Auth\magic_link_message',
        'magic-link-email'            => 'IgniterShop\Users\Views\Email\magic_link_email',
        'password_set'                => 'IgniterShop\Users\Views\Shop\Auth\password_set',
    ];

    /**
     * Customers land on their account after signing in; staff go to the
     * admin (see loginRedirect()). A forced password reset (staff invite,
     * or set by a superadmin) leads to the page where the user sets a new
     * password.
     *
     * @var array<string, string>
     */
    public array $redirects = [
        'register'          => '/',
        'login'             => '/account',
        'logout'            => 'login',
        'force_reset'       => 'password-set',
        'permission_denied' => '/',
        'group_denied'      => '/',
    ];

    public int $minimumPasswordLength = 10;

    /**
     * PwnedValidator checks the password against Have I Been Pwned using
     * k-anonymity: only the first five characters of its SHA-1 hash leave
     * the server.
     */
    public array $passwordValidators = [
        CompositionValidator::class,
        NothingPersonalValidator::class,
        DictionaryValidator::class,
        PwnedValidator::class,
    ];

    public string $userProvider = UserModel::class;

    /**
     * The page the user wanted before signing in wins. Otherwise staff go to
     * the admin dashboard, as with the dev login, and customers to their
     * account ($redirects['login']).
     */
    #[Override]
    public function loginRedirect(): string
    {
        $user = auth()->user();

        if (session()->getTempdata('beforeLoginUrl') === null && $user !== null && $user->can('admin.access')) {
            return url_to('admin-dashboard');
        }

        return parent::loginRedirect();
    }
}
