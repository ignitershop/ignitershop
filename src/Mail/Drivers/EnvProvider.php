<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Drivers;

use IgniterShop\Mail\Contracts\MailProviderInterface;
use Override;

/**
 * Config\Email as the server sets it in .env (email.*): nothing to fill in
 * the admin. The default, so an installation behaves as before until the
 * admin picks a provider.
 */
class EnvProvider implements MailProviderInterface
{
    #[Override]
    public function label(): string
    {
        return lang('Mail.providers.env.label');
    }

    #[Override]
    public function description(): string
    {
        return lang('Mail.providers.env.description');
    }

    #[Override]
    public function fields(): array
    {
        return [];
    }

    #[Override]
    public function rules(): array
    {
        return [];
    }

    #[Override]
    public function emailConfig(array $settings): array
    {
        return [];
    }
}
