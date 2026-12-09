<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Config;

use CodeIgniter\Config\BaseConfig;
use IgniterShop\Mail\Contracts\EmailLinkProviderInterface;
use IgniterShop\Mail\Contracts\MailProviderInterface;
use IgniterShop\Mail\Drivers\EnvProvider;
use IgniterShop\Mail\Drivers\GoogleWorkspaceRelayProvider;
use IgniterShop\Mail\Drivers\SmtpProvider;

/**
 * Outgoing e-mail. The values below are defaults; the admin stores its own
 * with codeigniter4/settings (setting('Mail.<field>')), which win. See
 * docs/mail.md.
 */
class Mail extends BaseConfig
{
    /**
     * The provider in use, a key of $providers. `env` sends with
     * Config\Email as set in .env (email.*), so an installation that never
     * opens the admin page behaves as before.
     */
    public string $provider = 'env';

    /**
     * Providers offered in the admin: id => class. An installation or a
     * domain adds its own from a Config/Registrar.php:
     *
     *     public static function Mail(): array
     *     {
     *         return ['providers' => ['postmark' => PostmarkProvider::class]];
     *     }
     *
     * @var array<string, class-string<MailProviderInterface>>
     */
    public array $providers = [
        'env'              => EnvProvider::class,
        'smtp'             => SmtpProvider::class,
        'google_workspace' => GoogleWorkspaceRelayProvider::class,
    ];

    /**
     * SMTP server, for providers that ask for one.
     */
    public string $host = '';

    public int $port = 587;

    /**
     * `tls` (STARTTLS), `ssl` (implicit TLS, usually port 465) or `none`.
     */
    public string $encryption = 'tls';

    /**
     * SMTP login. Empty: no SMTP AUTH (e.g. a relay that trusts the
     * server's IP address).
     */
    public string $username = '';

    /**
     * The SMTP password, encrypted with the app's encryption key
     * (Libraries\SecretCipher). Never put a plain password here; with .env,
     * use the `env` provider and email.SMTPPass instead.
     */
    public string $password = '';

    /**
     * The name the shop gives in the SMTP greeting (EHLO). Empty: the
     * request's host name, which is missing in CLI jobs (queues, tasks), so
     * set it when a relay checks it.
     */
    public string $heloHostname = '';

    /**
     * Sender. Empty: Config\Email::$fromEmail.
     */
    public string $fromEmail = '';

    /**
     * Sender name. Empty: Config\Email::$fromName, else the shop name
     * (IgniterShop\Shop\Config\Shop::$name).
     */
    public string $fromName = '';

    /**
     * Where customers' replies go. Empty: the sender.
     */
    public string $replyTo = '';

    /**
     * Customer e-mails (not the staff's) can end with a signature, have a
     * help line under the card, a social link and links in the footer. All
     * are off until set; the texts are language keys (Mail.email.*), so
     * they are translated: the signature (`signature.line`, `.name`,
     * `.tagline`, empty = none) and the social link's label
     * (`social.label`).
     *
     * "Questions? Just reply to this e-mail." under the card.
     */
    public bool $emailHelpLine = false;

    /**
     * Address of the social link under the card (an http(s) URL), shown
     * with the label `Mail.email.social.label`. Empty: no link.
     */
    public string $emailSocialUrl = '';

    /**
     * Font stack of the signature. Web-safe script fonts only.
     */
    public string $emailSignatureFont = "'Brush Script MT', 'Segoe Script', cursive";

    /**
     * Links to the terms, the returns and the contact pages in the footer
     * of customer e-mails, when those pages are published.
     */
    public bool $emailFooterLinks = false;

    /**
     * Classes that supply the footer links. Another domain appends its own
     * from its Config/Registrar.php (the list is appended to, written out
     * by `order`, 100 when left out):
     *
     *     public static function Mail(): array
     *     {
     *         return ['linkProviders' => [['class' => EmailLinks::class, 'order' => 30]]];
     *     }
     *
     * @var list<array{class: class-string<EmailLinkProviderInterface>, order?: int}|class-string<EmailLinkProviderInterface>>
     */
    public array $linkProviders = [];

    /**
     * Seconds to wait for the SMTP server.
     */
    public int $timeout = 10;

    /**
     * Background of the main button in e-mails (Views/Email/frame), a hex
     * colour. Neutral by default; an installation sets its brand colour.
     */
    public string $emailAccentColor = '#1c1917';

    /**
     * $emailAccentColor when it is a hex colour, else the neutral default:
     * it goes into bgcolor as is, as mail clients trip over entities there.
     */
    public function accentColor(): string
    {
        return preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $this->emailAccentColor) === 1 ? $this->emailAccentColor : '#1c1917';
    }
}
