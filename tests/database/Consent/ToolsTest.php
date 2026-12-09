<?php

declare(strict_types=1);

namespace Tests\Database\Consent;

use CodeIgniter\Config\Services;
use CodeIgniter\Test\TestLogger;
use IgniterShop\Consent\Config\Consent as ConsentConfig;
use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class ToolsTest extends DatabaseTestCase
{
    public function testWithoutToolsThereIsNothingToAskOrAllow(): void
    {
        $tools = new Tools();

        $this->assertFalse($tools->needsConsent());
        $this->assertSame([], $tools->contentSecurityPolicy());
        $this->assertNull($tools->umami());
        $this->assertSame(1, $tools->version());
    }

    public function testOnlyWellFormedIdsAreUsed(): void
    {
        service('settings')->set('Consent.ga4Ids', 'G-ABC123, nonsense, G-XYZ789"><script>');
        service('settings')->set('Consent.googleAdsId', 'AW-1234567');
        service('settings')->set('Consent.metaPixelId', '12ab');

        $tools = new Tools();

        $this->assertSame(['G-ABC123'], $tools->ga4Ids());
        $this->assertSame('AW-1234567', $tools->googleAdsId());
        $this->assertNull($tools->metaPixelId());
        $this->assertTrue($tools->needsConsent());
    }

    public function testThePolicyAllowsOnlyTheConfiguredTools(): void
    {
        service('settings')->set('Consent.ga4Ids', 'G-ABC123');
        service('settings')->set('Consent.umamiSrc', 'https://stats.example.com:8443/script.js');
        service('settings')->set('Consent.umamiWebsiteId', '1a2b3c4d-1234-5678-9abc-123456789abc');

        $policy = (new Tools())->contentSecurityPolicy();

        $this->assertContains('https://www.googletagmanager.com', $policy['scriptSrc']);
        $this->assertContains('https://stats.example.com:8443', $policy['scriptSrc']);
        $this->assertContains('https://*.google-analytics.com', $policy['connectSrc']);
        $this->assertNotContains('https://connect.facebook.net', $policy['scriptSrc']);
        $this->assertArrayNotHasKey('frameSrc', $policy);
    }

    public function testGoogleAdsAllowsOnlyTheConfiguredGoogleCountryDomains(): void
    {
        service('settings')->set('Consent.googleAdsId', 'AW-1234567');
        config(ConsentConfig::class)->googleRegionalOrigins = [];

        $policy = (new Tools())->contentSecurityPolicy();

        $this->assertContains('https://www.google.com', $policy['imageSrc']);
        $this->assertContains('https://www.google.com', $policy['connectSrc']);
        $this->assertSame([], array_values(array_filter(
            [...$policy['imageSrc'], ...$policy['connectSrc']],
            static fn (string $source): bool => str_starts_with($source, 'https://www.google.') && $source !== 'https://www.google.com',
        )));

        config(ConsentConfig::class)->googleRegionalOrigins = [
            'https://www.google.de',
            ' HTTPS://www.google.co.uk ',
            'https://www.google.de',
            'https://www.google.com',
            'https://www.google.evil.example',
            'https://evil.example',
            'http://www.google.fr',
            "https://www.google.it 'unsafe-inline'",
        ];

        $tools  = new Tools();
        $policy = $tools->contentSecurityPolicy();

        $this->assertSame(['https://www.google.de', 'https://www.google.co.uk'], $tools->googleRegionalOrigins());
        $this->assertContains('https://www.google.de', $policy['imageSrc']);
        $this->assertContains('https://www.google.co.uk', $policy['connectSrc']);
        $this->assertNotContains('https://evil.example', $policy['imageSrc']);
        $this->assertNotContains('https://www.google.evil.example', $policy['connectSrc']);
    }

    public function testCountryDomainsNeedGoogleAds(): void
    {
        service('settings')->set('Consent.ga4Ids', 'G-ABC123');
        config(ConsentConfig::class)->googleRegionalOrigins = ['https://www.google.de'];

        $policy = (new Tools())->contentSecurityPolicy();

        $this->assertNotContains('https://www.google.de', $policy['imageSrc']);
        $this->assertNotContains('https://www.google.de', $policy['connectSrc']);
    }

    public function testUmamiNeedsAnHttpsUrlAndAnId(): void
    {
        service('settings')->set('Consent.umamiSrc', 'http://stats.example.com/script.js');
        service('settings')->set('Consent.umamiWebsiteId', '1a2b3c4d-1234-5678-9abc-123456789abc');

        $this->assertNull((new Tools())->umami());
        $this->assertFalse(Tools::isHttpsUrl('https://user@evil.example.com/x.js'));
        $this->assertFalse(Tools::isHttpsUrl('javascript:alert(1)'));
        $this->assertTrue(Tools::isHttpsUrl('https://stats.example.com/script.js'));
    }

    public function testWithoutASettingsTableNothingIsQueriedOrLogged(): void
    {
        // php spark app:init on an empty database builds the CSP before its
        // migrations create the settings table
        $settings = config('Settings');
        $table    = $settings->database['table'];

        $settings->database['table'] = 'missing_settings_probe';
        Services::resetSingle('settings');

        try {
            $this->assertSame([], Tools::safeContentSecurityPolicy());
            $this->assertFalse(TestLogger::didLog('error', 'missing_settings_probe', false));
        } finally {
            $settings->database['table'] = $table;
            Services::resetSingle('settings');
        }
    }
}
