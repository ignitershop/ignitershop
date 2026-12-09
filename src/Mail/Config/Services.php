<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Config;

use CodeIgniter\Config\BaseService;
use CodeIgniter\Email\Email;
use Config\Email as EmailConfig;
use IgniterShop\Mail\Libraries\Mailer;
use IgniterShop\Mail\Services\MailSettings;

class Services extends BaseService
{
    /**
     * The mailer behind service('email'): CI4's Email (Libraries\Mailer)
     * configured by Config\Email with the provider and sender chosen in
     * Settings › E-mail on top. An explicit config is used as given. The
     * return type is Email, so tests can inject CI4's MockEmail.
     *
     * @param array<string, mixed>|EmailConfig|null $config
     */
    public static function email($config = null, bool $getShared = true): Email
    {
        if ($getShared) {
            return static::getSharedInstance('email', $config);
        }

        if ($config instanceof EmailConfig || (is_array($config) && $config !== [])) {
            return new Mailer($config);
        }

        return new Mailer([...get_object_vars(config(EmailConfig::class)), ...MailSettings::safeEmailConfig()]);
    }
}
