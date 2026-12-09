<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use IgniterShop\Users\Jobs\StaffInviteJob;
use IgniterShop\Users\Models\UserModel;
use RuntimeException;

/**
 * The invite e-mail for a new staff member. queue() pushes a job
 * (StaffInviteJob, registered as `staff-invite`); the queue worker calls
 * send(), which creates a one-time login link (a Shield magic-link token
 * valid for Auth::$staffInviteLifetime) and mails it. The token is made
 * when the mail is sent, so it never sits in the queue table.
 *
 * @internal
 */
final class StaffInviteMailer
{
    public const string JOB = 'staff-invite';

    /**
     * Name of the invite's magic-link identity. A login link the user asks
     * for does not replace a valid invite (MagicLinkController).
     */
    public const string IDENTITY_NAME = 'staff-invite';

    /**
     * @see StaffInviteJob
     */
    public function queue(User $user): bool
    {
        $request = service('request');
        $result  = service('queue')->push((string) setting('Auth.mailQueue'), self::JOB, [
            'user_id'    => (int) $user->id,
            'locale'     => $request instanceof IncomingRequest ? $request->getLocale() : '',
            'ip_address' => $request instanceof IncomingRequest ? $request->getIPAddress() : '',
            'user_agent' => $request instanceof IncomingRequest ? mb_substr((string) $request->getUserAgent(), 0, 255) : '',
        ]);

        if (! $result->getStatus()) {
            log_message('error', 'Staff invite for user {id} could not be queued: {error}', [
                'id'    => $user->id,
                'error' => (string) $result->getError(),
            ]);
        }

        return $result->getStatus();
    }

    /**
     * Sends the invite now. A deactivated or deleted user gets nothing.
     *
     * @param array{locale?: string, ip_address?: string, user_agent?: string} $context who invited, for the e-mail footer
     *
     * @throws RuntimeException when the mail cannot be sent (the queue retries)
     */
    public function send(int $userId, array $context = []): void
    {
        $user = model(UserModel::class, false)->findById($userId);

        if (! $user instanceof User || $user->isBanned() || $user->email === null) {
            log_message('warning', 'Staff invite: user {id} does not exist or is deactivated.', ['id' => $userId]);

            return;
        }

        $language = service('language');
        $previous = $language->getLocale();
        $locale   = $context['locale'] ?? '';
        $language->setLocale(in_array($locale, config('App')->supportedLocales, true) ? $locale : $previous);

        try {
            $email = service('email');
            $email->clear();
            $email->setTo($user->email)
                ->setSubject(lang('Users.staff.invite.subject', [(string) setting('Shop.name')]))
                ->setMessage($this->render($user, $this->createToken($user), $context));

            if (! $email->send(false)) {
                throw new RuntimeException('Staff invite for user ' . $userId . ' was not sent. ' . $email->printDebugger(['headers']));
            }
        } finally {
            $language->setLocale($previous);
        }
    }

    /**
     * The HTML body, in the current language.
     *
     * @param array{locale?: string, ip_address?: string, user_agent?: string} $context
     */
    public function render(User $user, string $token, array $context = []): string
    {
        return view('IgniterShop\Users\Views\Email\staff_invite_email', [
            'user'      => $user,
            'link'      => url_to('verify-magic-link') . '?token=' . urlencode($token),
            'days'      => intdiv((int) setting('Auth.staffInviteLifetime'), DAY),
            'ipAddress' => $context['ip_address'] ?? '',
            'userAgent' => $context['user_agent'] ?? '',
            'date'      => Time::now()->toDateTimeString(),
        ], ['saveData' => false]);
    }

    /**
     * A new one-time login token; any earlier one stops working.
     */
    private function createToken(User $user): string
    {
        helper('text');

        $identities = model(UserIdentityModel::class);
        $identities->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);

        $token = random_string('crypto', 20);

        $identities->insert([
            'user_id' => $user->id,
            'type'    => Session::ID_TYPE_MAGIC_LINK,
            'name'    => self::IDENTITY_NAME,
            'secret'  => $token,
            'expires' => Time::now()->addSeconds((int) setting('Auth.staffInviteLifetime')),
        ]);

        return $token;
    }
}
