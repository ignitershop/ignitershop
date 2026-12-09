<?php

declare(strict_types=1);

namespace IgniterShop\Consent\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Cookie consent and the measuring tools, see docs/consent.md. These are
 * defaults (overridable in .env with the prefix `consent.`); Marketing ›
 * Cookies and measuring stores the tool ids and the consent version with
 * codeigniter4/settings (setting('Consent.<field>')), which win.
 */
class Consent extends BaseConfig
{
    /**
     * Name of the first-party cookie that holds the visitor's choice. It is
     * strictly necessary (it remembers the answer), so it needs no consent.
     */
    public string $cookieName = 'consent';

    /**
     * Days a choice is kept before the banner asks again.
     */
    public int $lifetimeDays = 180;

    /**
     * Raised in the admin to ask every visitor again (new tools, new
     * purposes). A stored choice of an older version counts as no choice.
     */
    public int $version = 1;

    /**
     * Google Analytics 4 measurement ids (G-…), comma-separated.
     */
    public string $ga4Ids = '';

    /**
     * Google Ads conversion id (AW-…).
     */
    public string $googleAdsId = '';

    /**
     * Meta (Facebook, Instagram) pixel id, digits.
     */
    public string $metaPixelId = '';

    /**
     * Umami script URL (https://…/script.js) and website id (UUID). Umami
     * stores no cookies and no personal data, so it runs without consent.
     */
    public string $umamiSrc = '';

    public string $umamiWebsiteId = '';

    /**
     * Country domains of Google (`https://www.google.<TLD>`) that Google Ads
     * sends its conversion and remarketing requests to, besides
     * www.google.com, for visitors from those countries. Google wants each
     * one listed in the Content-Security-Policy (img-src, connect-src). A
     * country pack appends its own; entries of another form are ignored.
     *
     * @var list<string>
     */
    public array $googleRegionalOrigins = [];
}
