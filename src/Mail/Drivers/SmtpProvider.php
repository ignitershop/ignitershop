<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Drivers;

use IgniterShop\Mail\Contracts\MailProviderInterface;
use Override;

/**
 * Any SMTP server: host, port, encryption and an optional login. Covers
 * transactional services (Resend, Postmark, Brevo, Amazon SES) and a
 * hosting's mail server.
 */
class SmtpProvider implements MailProviderInterface
{
    #[Override]
    public function label(): string
    {
        return lang('Mail.providers.smtp.label');
    }

    #[Override]
    public function description(): string
    {
        return lang('Mail.providers.smtp.description');
    }

    #[Override]
    public function fields(): array
    {
        return ['host', 'port', 'encryption', 'username', 'password', 'heloHostname'];
    }

    #[Override]
    public function rules(): array
    {
        return [
            'host'         => 'required|max_length[255]|valid_mail_host',
            'port'         => 'required|is_natural_no_zero|less_than_equal_to[65535]',
            'encryption'   => 'required|in_list[tls,ssl,none]',
            'username'     => 'permit_empty|max_length[255]',
            'heloHostname' => 'permit_empty|max_length[255]|valid_mail_host',
        ];
    }

    #[Override]
    public function emailConfig(array $settings): array
    {
        return [
            'protocol'     => 'smtp',
            'SMTPHost'     => $settings['host'],
            'SMTPPort'     => $settings['port'],
            'SMTPCrypto'   => $settings['encryption'] === 'none' ? '' : $settings['encryption'],
            'SMTPUser'     => $settings['username'],
            'SMTPPass'     => $settings['username'] === '' ? '' : $settings['password'],
            'SMTPTimeout'  => $settings['timeout'],
            'heloHostname' => $settings['heloHostname'],
        ];
    }
}
