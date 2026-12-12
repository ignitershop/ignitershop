<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Libraries;

use CodeIgniter\Settings\Config\Settings as SettingsConfig;
use IgniterShop\Consent\Config\Consent as ConsentConfig;
use Throwable;

/**
 * The measuring tools set in Marketing › Cookies and measuring, read
 * through setting('Consent.*') over Config\Consent. Every id is checked
 * against its format before it reaches a page or the CSP, so a bad value
 * is simply left out.
 *
 * @internal
 */
final class Tools
{
    public const string GA4_PATTERN      = '/\AG-[A-Z0-9]{4,20}\z/';
    public const string ADS_PATTERN      = '/\AAW-[0-9]{5,20}\z/';
    public const string META_PATTERN     = '/\A[0-9]{5,20}\z/';
    public const string UMAMI_ID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

    /**
     * A Google country domain: www.google.sk, www.google.co.uk, www.google.com.au.
     */
    public const string GOOGLE_REGIONAL_PATTERN = '/\Ahttps:\/\/www\.google\.(?:[a-z]{2,3}|(?:co|com)\.[a-z]{2})\z/';

    /**
     * Google Analytics 4 ids.
     *
     * @return list<string>
     */
    public function ga4Ids(): array
    {
        $ids = array_map(trim(...), explode(',', $this->value('ga4Ids')));

        return array_values(array_filter($ids, static fn (string $id): bool => preg_match(self::GA4_PATTERN, $id) === 1));
    }

    public function googleAdsId(): ?string
    {
        return $this->matching('googleAdsId', self::ADS_PATTERN);
    }

    public function metaPixelId(): ?string
    {
        return $this->matching('metaPixelId', self::META_PATTERN);
    }

    /**
     * The Umami script URL and website id, or null when not both are set.
     *
     * @return array{src: string, websiteId: string}|null
     */
    public function umami(): ?array
    {
        $src = $this->value('umamiSrc');
        $id  = $this->matching('umamiWebsiteId', self::UMAMI_ID_PATTERN);

        return self::isHttpsUrl($src) && $id !== null ? ['src' => $src, 'websiteId' => $id] : null;
    }

    /**
     * Whether any tool needs consent (so the banner has something to ask).
     */
    public function needsConsent(): bool
    {
        return $this->ga4Ids() !== [] || $this->googleAdsId() !== null || $this->metaPixelId() !== null;
    }

    /**
     * The optional categories the configured tools make worth asking about,
     * with the names of their tools: analytics for Google Analytics 4,
     * marketing for Google Ads and the Meta pixel. A category without a tool
     * is never offered. For example:
     * ['analytics' => 'Google Analytics', 'marketing' => 'Google Ads, Meta'].
     *
     * @return array<string, string>
     */
    public function offer(): array
    {
        $offer = [];

        foreach (['analytics' => $this->analyticsNames(), 'marketing' => $this->marketingNames()] as $category => $names) {
            if ($names !== []) {
                $offer[$category] = implode(', ', $names);
            }
        }

        return $offer;
    }

    /**
     * The tool names (brand names, not translated) behind analytics.
     *
     * @return list<string>
     */
    public function analyticsNames(): array
    {
        return $this->ga4Ids() === [] ? [] : ['Google Analytics'];
    }

    /**
     * The tool names behind marketing.
     *
     * @return list<string>
     */
    public function marketingNames(): array
    {
        return array_values(array_filter([
            $this->googleAdsId() !== null ? 'Google Ads' : null,
            $this->metaPixelId() !== null ? 'Meta' : null,
        ]));
    }

    /**
     * The Google country domains of Consent::$googleRegionalOrigins, only
     * those of the form `https://www.google.<TLD>` (each once), so the
     * config cannot open the CSP to another host.
     *
     * @return list<string>
     */
    public function googleRegionalOrigins(): array
    {
        $origins = [];

        foreach (config(ConsentConfig::class)->googleRegionalOrigins as $origin) {
            $origin = is_string($origin) ? strtolower(trim($origin)) : '';

            if (preg_match(self::GOOGLE_REGIONAL_PATTERN, $origin) === 1 && $origin !== 'https://www.google.com') {
                $origins[$origin] = $origin;
            }
        }

        return array_values($origins);
    }

    public function version(): int
    {
        return max(1, (int) $this->value('version'));
    }

    /**
     * The origins the configured tools load from and send to, by CSP
     * directive (the app Registrar adds them). Nothing without tools.
     *
     * @return array<string, list<string>>
     */
    public function contentSecurityPolicy(): array
    {
        $policy = ['scriptSrc' => [], 'connectSrc' => [], 'imageSrc' => [], 'frameSrc' => []];

        if ($this->ga4Ids() !== [] || $this->googleAdsId() !== null) {
            $policy['scriptSrc'][]  = 'https://www.googletagmanager.com';
            $policy['connectSrc'][] = 'https://www.googletagmanager.com';
            $policy['connectSrc'][] = 'https://*.google-analytics.com';
            $policy['connectSrc'][] = 'https://*.analytics.google.com';
            $policy['imageSrc'][]   = 'https://www.googletagmanager.com';
            $policy['imageSrc'][]   = 'https://*.google-analytics.com';
        }

        if ($this->googleAdsId() !== null) {
            $policy['scriptSrc'][]  = 'https://googleads.g.doubleclick.net';
            $policy['connectSrc'][] = 'https://*.doubleclick.net';
            $policy['connectSrc'][] = 'https://www.google.com';
            $policy['imageSrc'][]   = 'https://*.doubleclick.net';
            $policy['imageSrc'][]   = 'https://www.google.com';
            $policy['frameSrc'][]   = 'https://td.doubleclick.net';

            foreach ($this->googleRegionalOrigins() as $origin) {
                $policy['connectSrc'][] = $origin;
                $policy['imageSrc'][]   = $origin;
            }
        }

        if ($this->metaPixelId() !== null) {
            $policy['scriptSrc'][]  = 'https://connect.facebook.net';
            $policy['connectSrc'][] = 'https://www.facebook.com';
            $policy['imageSrc'][]   = 'https://www.facebook.com';
        }

        $umami = $this->umami();

        if ($umami !== null) {
            $origin                 = self::origin($umami['src']);
            $policy['scriptSrc'][]  = $origin;
            $policy['connectSrc'][] = $origin;
        }

        return array_filter($policy, static fn (array $sources): bool => $sources !== []);
    }

    /**
     * The policy for the app Registrar, which runs before anything else may
     * be ready (no database during an install): nothing when the settings
     * cannot be read.
     *
     * @return array<string, list<string>>
     */
    public static function safeContentSecurityPolicy(): array
    {
        if (! self::settingsTableExists()) {
            return [];
        }

        try {
            return (new self())->contentSecurityPolicy();
        } catch (Throwable) {
            return [];
        }
    }

    public static function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && preg_match('/\s/', $url) !== 1;
    }

    /**
     * Whether the settings table is there. Every spark command builds the
     * CSP while it boots, `php spark app:init` on an empty database too,
     * before its migrations create the table; checking first keeps the
     * failed query out of the log. Web requests skip the check: a shop
     * that serves pages is installed.
     */
    private static function settingsTableExists(): bool
    {
        $config = config('Settings');

        if (! is_cli() || ! $config instanceof SettingsConfig || ! in_array('database', $config->handlers, true)) {
            return true;
        }

        try {
            return db_connect($config->database['group'] ?? null)->tableExists((string) ($config->database['table'] ?? 'settings'));
        } catch (Throwable) {
            return false;
        }
    }

    private static function origin(string $url): string
    {
        $parts = (array) parse_url($url);

        return 'https://' . strtolower((string) ($parts['host'] ?? '')) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    private function matching(string $field, string $pattern): ?string
    {
        $value = $this->value($field);

        return preg_match($pattern, $value) === 1 ? $value : null;
    }

    private function value(string $field): string
    {
        $value = function_exists('setting') ? setting('Consent.' . $field) : null;
        $value ??= config(ConsentConfig::class)->{$field};

        return trim(is_scalar($value) ? (string) $value : '');
    }
}
