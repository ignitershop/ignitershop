<?php

declare(strict_types=1);

namespace IgniterShop\Mail\Libraries;

use IgniterShop\Core\Libraries\OrderedList;
use IgniterShop\Mail\Config\Mail;
use IgniterShop\Mail\Contracts\EmailLinkProviderInterface;
use InvalidArgumentException;
use Throwable;

/**
 * What a customer e-mail gets on top of the frame, each part optional: the
 * signature, the help line under the card, a social link and the footer
 * links. Every part is HTML with inline styles, empty when it is not set.
 *
 * @internal
 */
final readonly class EmailExtras
{
    private const string DEFAULT_SIGNATURE_FONT = "'Brush Script MT', 'Segoe Script', cursive";

    private Mail $config;

    public function __construct(?Mail $config = null)
    {
        $this->config = $config ?? config(Mail::class);
    }

    /**
     * The signature, inside the card: a line, the signature itself in a
     * script font and a line under it. Empty when the three language keys
     * are empty.
     */
    public function signature(string $locale): string
    {
        $line    = self::text('Mail.email.signature.line', $locale);
        $name    = self::text('Mail.email.signature.name', $locale);
        $tagline = self::text('Mail.email.signature.tagline', $locale);

        if ($line === '' && $name === '' && $tagline === '') {
            return '';
        }

        return view('IgniterShop\Mail\Views\Email\_signature', [
            'line' => $line, 'name' => $name, 'tagline' => $tagline, 'font' => $this->signatureFont(),
        ], ['saveData' => false]);
    }

    /**
     * Under the card: the help line and the social link.
     */
    public function help(string $locale): string
    {
        $help   = $this->config->emailHelpLine ? self::text('Mail.email.helpLine', $locale) : '';
        $label  = self::text('Mail.email.social.label', $locale);
        $social = $label !== '' && self::isUrl($this->config->emailSocialUrl) ? ['label' => $label, 'url' => $this->config->emailSocialUrl] : null;

        if ($help === '' && $social === null) {
            return '';
        }

        return view('IgniterShop\Mail\Views\Email\_help', ['help' => $help, 'social' => $social], ['saveData' => false]);
    }

    /**
     * The links of the registered providers, in the footer. Empty unless
     * Mail::$emailFooterLinks is on.
     */
    public function footerLinks(string $locale): string
    {
        if (! $this->config->emailFooterLinks) {
            return '';
        }

        $links = [];

        foreach (OrderedList::classes($this->config->linkProviders) as $class) {
            // A broken provider must not stop the e-mail: the queue would retry it for ever
            try {
                $provider = new $class();

                if (! $provider instanceof EmailLinkProviderInterface) {
                    throw new InvalidArgumentException($class . ' does not implement ' . EmailLinkProviderInterface::class . '.');
                }

                foreach ($provider->links($locale) as $link) {
                    // A link needs a label and an http(s) address, whatever a provider returns
                    if (is_string($link['url'] ?? null) && is_string($link['label'] ?? null) && trim($link['label']) !== '' && self::isUrl($link['url'])) {
                        $links[] = ['label' => trim($link['label']), 'url' => $link['url']];
                    }
                }
            } catch (Throwable $e) {
                log_message('error', 'E-mail footer links: provider {class} skipped: {message}', ['class' => $class, 'message' => $e->getMessage()]);
            }
        }

        return $links === [] ? '' : view('IgniterShop\Mail\Views\Email\_links', ['links' => $links], ['saveData' => false]);
    }

    private function signatureFont(): string
    {
        $font = trim($this->config->emailSignatureFont);

        return $font !== '' && strlen($font) <= 200 && preg_match('/\A[\w ,\'-]+\z/', $font) === 1 ? $font : self::DEFAULT_SIGNATURE_FONT;
    }

    private static function isUrl(string $url): bool
    {
        return preg_match('#\Ahttps?://[^\s"<>]+\z#i', $url) === 1;
    }

    /**
     * A language line, empty when it is not set (the key comes back as is
     * when a line is missing).
     */
    private static function text(string $key, string $locale): string
    {
        $text = trim(lang($key, [], $locale));

        return $text === $key ? '' : $text;
    }
}
