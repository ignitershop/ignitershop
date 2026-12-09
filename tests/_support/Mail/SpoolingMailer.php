<?php

declare(strict_types=1);

namespace Tests\Support\Mail;

use IgniterShop\Mail\Libraries\Mailer;
use Override;

/**
 * A Mailer that builds the message but does not deliver it, with the
 * Reply-To header readable.
 */
final class SpoolingMailer extends Mailer
{
    public function replyTo(): string
    {
        return (string) ($this->headers['Reply-To'] ?? '');
    }

    #[Override]
    protected function spoolEmail()
    {
        return true;
    }
}
