<?php

declare(strict_types=1);

namespace IgniterShop\Users\Libraries;

use CodeIgniter\Shield\Entities\User;

/**
 * The notice that goes to an account's address when a password was set on
 * an account that had none, so the owner can tell if it was not them.
 *
 * @internal
 */
final class PasswordSetNotice
{
    public function send(User $user): void
    {
        $mail = service('email');
        $mail->clear();
        $mail->setTo((string) $user->email);
        $mail->setSubject(lang('Users.passwordSetNotice.subject'));
        $mail->setMessage(view('IgniterShop\Users\Views\Email\password_set_notice', [
            'user'      => $user,
            'ipAddress' => service('request')->getIPAddress(),
            'userAgent' => (string) service('request')->getUserAgent(),
            'date'      => date('Y-m-d H:i:s'),
        ], ['saveData' => false]));

        if (! $mail->send(false)) {
            log_message('error', 'Password notice for user {id} was not sent.', ['id' => $user->id]);
        }
    }
}
