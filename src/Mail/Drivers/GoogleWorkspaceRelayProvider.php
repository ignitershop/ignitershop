<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Drivers;

use IgniterShop\Mail\Contracts\MailProviderInterface;
use Override;

/**
 * The SMTP relay of Google Workspace (smtp-relay.gmail.com:587, STARTTLS).
 * Workspace admins turn it on in the Admin console (Apps › Google
 * Workspace › Gmail › Routing › SMTP relay service), usually trusting the
 * server's public IP address, so no login is needed. A login (a user's
 * address and an app password) is for servers without a fixed IP.
 *
 * Google rejects a greeting from "localhost", so the EHLO host name is
 * required: the shop's domain.
 */
class GoogleWorkspaceRelayProvider implements MailProviderInterface
{
    public const string HOST = 'smtp-relay.gmail.com';
    public const int PORT    = 587;

    #[Override]
    public function label(): string
    {
        return lang('Mail.providers.google_workspace.label');
    }

    #[Override]
    public function description(): string
    {
        return lang('Mail.providers.google_workspace.description');
    }

    #[Override]
    public function fields(): array
    {
        return ['heloHostname', 'username', 'password'];
    }

    #[Override]
    public function rules(): array
    {
        return [
            'heloHostname' => 'required|max_length[255]|valid_mail_host',
            'username'     => 'permit_empty|valid_email|max_length[255]',
        ];
    }

    #[Override]
    public function emailConfig(array $settings): array
    {
        return [
            'protocol'     => 'smtp',
            'SMTPHost'     => self::HOST,
            'SMTPPort'     => self::PORT,
            'SMTPCrypto'   => 'tls',
            'SMTPUser'     => $settings['username'],
            'SMTPPass'     => $settings['username'] === '' ? '' : $settings['password'],
            'SMTPTimeout'  => $settings['timeout'],
            'heloHostname' => $settings['heloHostname'],
        ];
    }
}
