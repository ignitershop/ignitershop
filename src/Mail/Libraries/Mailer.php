<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Libraries;

use CodeIgniter\Email\Email;
use Config\App;
use Override;

/**
 * CI4 Email with two settings it lacks:
 *
 * - `heloHostname`: the name in the SMTP greeting. CI4 takes it from the
 *   request, so CLI jobs would greet with the machine's or container's name,
 *   which relays such as Google Workspace's reject; without one the host of
 *   app.baseURL is used.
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

    /**
     * The configured name, else the host of app.baseURL (CLI jobs have no
     * request, and CI4 would fall back to the machine's or container's name),
     * else CI4's own choice.
     */
    #[Override]
    protected function getHostname()
    {
        if ($this->heloHostname !== '') {
            return $this->heloHostname;
        }

        $host = parse_url(config(App::class)->baseURL, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : parent::getHostname();
    }
}
