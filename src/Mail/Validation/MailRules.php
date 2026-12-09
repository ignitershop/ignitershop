<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Validation;

/**
 * Validation rules of the mail settings, registered in Config\Registrar.
 *
 * @internal
 */
final class MailRules
{
    /**
     * A host name or an IP address: letters, digits and hyphens in dot-
     * separated labels ("smtp.example.com", "mailpit", "192.0.2.10").
     */
    public function valid_mail_host(?string $str = null, ?string &$error = null): bool
    {
        if ($str === null || $str === '') {
            return true;
        }

        if (strlen($str) <= 253 && preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/i', $str) === 1) {
            return true;
        }

        $line  = lang('Mail.validation.host');
        $error = is_string($line) ? $line : 'Mail.validation.host';

        return false;
    }
}
