<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Libraries;

use CodeIgniter\Email\Email;
use Override;

/**
 * CI4 Email with two settings it lacks:
 *
 * - `heloHostname`: the name in the SMTP greeting. CI4 takes it from the
 *   request, so CLI jobs greet as "localhost.localdomain", which relays
 *   such as Google Workspace's reject.
 * - `replyToEmail` / `replyToName`: a default Reply-To for every message
 *   that does not set its own.
 *
 * IgniterShop\Mail\Config\Services::email() returns it, so every mailer gets
 * it through service('email').
 */
class Mailer extends Email
{
    /**
     * @var string
     */
    public $heloHostname = '';

    /**
     * @var string
     */
    public $replyToEmail = '';

    /**
     * @var string
     */
    public $replyToName = '';

    /**
     * @param bool $autoClear
     */
    #[Override]
    public function send($autoClear = true)
    {
        if (! $this->replyToFlag && $this->replyToEmail !== '') {
            $this->setReplyTo($this->replyToEmail, $this->replyToName);
        }

        return parent::send($autoClear);
    }

    #[Override]
    protected function getHostname()
    {
        return $this->heloHostname !== '' ? $this->heloHostname : parent::getHostname();
    }
}
