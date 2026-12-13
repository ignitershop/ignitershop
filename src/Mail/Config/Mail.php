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
     * The name the shop gives in the SMTP greeting (EHLO), with every
     * provider including `env` (mail.heloHostname in .env). Empty: the host
     * of app.baseURL, then CI4's choice (the request's host, which CLI jobs
     * lack, then the machine's name).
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
     * Whether customer e-mails (not the staff's) have the help line under
     * the card, "Questions? Just reply to this e-mail." (language key
     * `Mail.email.helpLine`).
     */
    public bool $emailHelpLine = false;

    /**
     * Address of the social link under the card of customer e-mails (an
     * http(s) URL), shown with the label `Mail.email.social.label`. Empty:
     * no link. The signature at the end of the card is set with the
     * language keys `Mail.email.signature.line`, `.name` and `.tagline`
     * (empty = none).
     */
    public string $emailSocialUrl = '';

    /**
     * Font stack of the signature: web-safe script fonts, names with spaces
     * in single quotes, at most 200 characters.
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
     * A raster logo (PNG, JPEG) for the header of e-mails, in place of the
     * shop's name: an absolute URL, or a path on this site (`/img/mail.png`),
     * which is made absolute. Not the storefront's logo, which is often SVG,
     * and many mail clients (Outlook, Gmail) do not show SVG. The alt text
     * is the shop's name. Empty: the name as text.
     */
    public string $emailLogo = '';

    /**
     * Width of $emailLogo in pixels (the logo is shown at this width, so
     * upload one twice as wide for sharp screens).
     */
    public int $emailLogoWidth = 160;

    /**
     * Colours of the e-mail frame (Views/Email/frame), hex colours: the page
     * behind the card, the card and its border, the text, and the muted text
     * of the footer. The border and the muted colour also draw the details
     * block under the sign-in e-mails.
     */
    public string $emailBackgroundColor = '#f5f5f4';

    public string $emailCardColor   = '#ffffff';
    public string $emailBorderColor = '#e7e5e4';
    public string $emailTextColor   = '#1c1917';
    public string $emailMutedColor  = '#78716c';

    /**
     * A bar across the top of the card, a hex colour. Empty: no bar.
     */
    public string $emailBarColor = '';

    /**
     * Text colour of the main button ($emailAccentColor is its background).
     */
    public string $emailButtonTextColor = '#ffffff';

    /**
     * Font stack of the e-mails (a CSS font-family value; web-safe fonts
     * only, mail clients do not load web fonts): names separated by commas,
     * a name with spaces in single quotes (never double), at most 200
     * characters. Anything else falls back to the default.
     */
    public string $emailFont = 'Helvetica, Arial, sans-serif';

    /**
     * Font stack of the headings and the header's name. Empty: $emailFont.
     */
    public string $emailHeadingFont = '';

    /**
     * $emailAccentColor when it is a hex colour, else the neutral default:
     * it goes into bgcolor as is, as mail clients trip over entities there.
     */
    public function accentColor(): string
    {
        return $this->hex($this->emailAccentColor, '#1c1917');
    }

    /**
     * The look of the e-mail frame, every value checked: a colour that is
     * not a hex colour, a font stack with odd characters or a logo that is
     * not an http(s) address falls back to the default (or to none).
     *
     * @return array{background: string, card: string, border: string, text: string, muted: string, bar: string, button: string, buttonText: string, font: string, headingFont: string, logo: string, logoWidth: int}
     */
    public function emailTheme(): array
    {
        $font = $this->fontStack($this->emailFont, 'Helvetica, Arial, sans-serif');

        return [
            'background'  => $this->hex($this->emailBackgroundColor, '#f5f5f4'),
            'card'        => $this->hex($this->emailCardColor, '#ffffff'),
            'border'      => $this->hex($this->emailBorderColor, '#e7e5e4'),
            'text'        => $this->hex($this->emailTextColor, '#1c1917'),
            'muted'       => $this->hex($this->emailMutedColor, '#78716c'),
            'bar'         => $this->hex($this->emailBarColor, ''),
            'button'      => $this->accentColor(),
            'buttonText'  => $this->hex($this->emailButtonTextColor, '#ffffff'),
            'font'        => $font,
            'headingFont' => $this->fontStack($this->emailHeadingFont, $font),
            'logo'        => $this->logoUrl(),
            'logoWidth'   => max(24, min(600, $this->emailLogoWidth)),
        ];
    }

    private function hex(string $value, string $default): string
    {
        return preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/i', $value) === 1 ? $value : $default;
    }

    private function fontStack(string $value, string $default): string
    {
        $value = trim($value);

        // Names separated by commas, each plain or in a pair of single quotes: an unbalanced quote (what .env loading can leave of a stack that starts or ends with a single-quoted name) would break the style attribute
        $name = "(?:[\\w -]+|'[\\w -]+')";

        return $value !== '' && strlen($value) <= 200 && preg_match('/\A' . $name . '(?:\s*,\s*' . $name . ')*\z/', $value) === 1 ? $value : $default;
    }

    private function logoUrl(): string
    {
        $logo = trim($this->emailLogo);

        if ($logo === '') {
            return '';
        }

        if (str_starts_with($logo, '/') && ! str_starts_with($logo, '//')) {
            helper('url');
            $logo = base_url(ltrim($logo, '/'));
        }

        return preg_match('#\Ahttps?://[^\s"<>]+\z#i', $logo) === 1 ? $logo : '';
    }
}
