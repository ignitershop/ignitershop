<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\ContentSecurityPolicy;
use IgniterShop\Consent\Libraries\ConsentChoice;
use IgniterShop\Consent\Libraries\ConsentCookie;
use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Consent\Services\ConsentSettings;
use IgniterShop\Testing\DatabaseTestCase;

/**
 * @internal
 */
final class ConsentTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected function tearDown(): void
    {
        Factories::reset('config');
        // withConsentCookie() writes the shared superglobals and injects a
        // request; never let either reach the next test
        service('incomingrequest', null, false)->setGlobal('cookie', []);
        Services::resetSingle('request');
        Services::resetSingle('incomingrequest');

        parent::tearDown();
    }

    public function testWithoutToolsThereIsNoBanner(): void
    {
        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('id="consent-state"', $body);
        $this->assertStringNotContainsString('data-consent-banner', $body);
    }

    public function testWithAToolTheBannerAsksAndNothingIsGrantedYet(): void
    {
        $this->useGoogleAnalytics();

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('data-consent-banner', $body);
        $this->assertStringContainsString(esc(lang('Consent.banner.acceptAll')), $body);
        $this->assertStringContainsString(esc(lang('Consent.banner.rejectAll')), $body);
        // Optional categories start unticked
        $this->assertDoesNotMatchRegularExpression('/name="(analytics|marketing)" value="1"[^>]*checked/', $body);
        $this->assertSame(['decided' => false, 'analytics' => false, 'marketing' => false, 'ga' => ['G-ABC123'], 'ads' => null, 'meta' => null], $this->state($body));
    }

    public function testAcceptingAllRecordsItAndSetsAnHttpOnlyCookie(): void
    {
        $this->useGoogleAnalytics();

        $result = $this->postWithToken('cookies', ['choice' => 'all', 'back' => '/c/hrnceky?page=2']);

        $result->assertRedirectTo(site_url('c/hrnceky?page=2'));
        $cookie = $result->response()->getCookie('consent');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertSame('Lax', $cookie->getSameSite());
        $this->seeInDatabase('consent_records', ['analytics' => 1, 'marketing' => 0, 'version' => 1]);
    }

    public function testRejectingAndCustomChoices(): void
    {
        $this->useGoogleAnalytics();

        $this->postWithToken('cookies', ['choice' => 'none', 'analytics' => '1', 'back' => '/']);
        $this->seeInDatabase('consent_records', ['analytics' => 0, 'marketing' => 0]);

        $this->postWithToken('cookies', ['choice' => 'custom', 'analytics' => '1', 'back' => '/']);
        $this->seeInDatabase('consent_records', ['analytics' => 1, 'marketing' => 0]);
    }

    public function testHtmxGetsAFullPageReload(): void
    {
        $this->useGoogleAnalytics();

        $result = $this->withHeaders(['HX-Request' => 'true', 'HX-Boosted' => 'true'])->postWithToken('cookies', ['choice' => 'all', 'back' => '/']);

        $result->assertHeader('HX-Redirect', site_url('/'));
    }

    public function testNeverRedirectsToAnotherSite(): void
    {
        foreach (['//evil.example.com', 'https://evil.example.com', '/\\evil.example.com'] as $back) {
            $this->postWithToken('cookies', ['choice' => 'none', 'back' => $back])->assertRedirectTo(site_url('/'));
        }
    }

    public function testAValidChoiceHidesTheBannerAndTellsTheScripts(): void
    {
        $this->useGoogleAnalytics();

        $this->withConsentCookie($this->cookieValue(1, true, false));
        $body = $this->body($this->get('/'));

        $this->assertStringNotContainsString('data-consent-banner', $body);
        $this->assertTrue($this->state($body)['decided']);
        $this->assertTrue($this->state($body)['analytics']);
        $this->assertFalse($this->state($body)['marketing']);
    }

    public function testAskingAgainMakesOlderChoicesCountForNothing(): void
    {
        $this->useGoogleAnalytics();
        service('settings')->set('Consent.version', 2);

        $this->withConsentCookie($this->cookieValue(1, true, true));
        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('data-consent-banner', $body);
        $this->assertFalse($this->state($body)['analytics']);
    }

    public function testTheSettingsPageAndTheFooterLink(): void
    {
        $this->useGoogleAnalytics();

        $page = $this->get('cookies');
        $page->assertOK();
        $page->assertSee(lang('Consent.page.title'));
        $page->assertSee(lang('Consent.page.toolGa'));
        // The page itself has the form, so no banner on top of it
        $this->assertStringNotContainsString('data-consent-banner', $this->body($page));

        $this->assertStringContainsString('href="' . esc(site_url('cookies'), 'attr') . '"', $this->body($this->get('/')));
    }

    public function testThePolicyAllowsGoogleOnlyOnceItIsSet(): void
    {
        $this->assertNotContains('https://www.googletagmanager.com', (array) config(ContentSecurityPolicy::class)->scriptSrc);

        $this->useGoogleAnalytics();
        Factories::reset('config');

        $this->assertContains('https://www.googletagmanager.com', (array) config(ContentSecurityPolicy::class)->scriptSrc);
        $this->assertContains('self', (array) config(ContentSecurityPolicy::class)->scriptSrc);
    }

    public function testUmamiLoadsWithoutConsent(): void
    {
        service('settings')->set('Consent.umamiSrc', 'https://stats.example.com/script.js');
        service('settings')->set('Consent.umamiWebsiteId', '1a2b3c4d-1234-5678-9abc-123456789abc');

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('<script defer src="' . esc('https://stats.example.com/script.js', 'attr') . '" data-website-id="1a2b3c4d-1234-5678-9abc-123456789abc"></script>', $body);
        // Cookieless: nothing to ask
        $this->assertStringNotContainsString('data-consent-banner', $body);
    }

    public function testOnlyAnalyticsToolAsksOnlyAboutAnalytics(): void
    {
        $this->useGoogleAnalytics();

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('name="analytics"', $body);
        $this->assertStringNotContainsString('name="marketing"', $body);
        $this->assertStringContainsString(esc(lang('Consent.banner.textAnalytics', ['Google Analytics'])), $body);
        $this->assertStringNotContainsString('Google Ads', $body);
        $this->assertStringNotContainsString('Meta', $body);
    }

    public function testOnlyMarketingToolsAskOnlyAboutMarketing(): void
    {
        service('settings')->set('Consent.googleAdsId', 'AW-123456789');
        service('settings')->set('Consent.metaPixelId', '123456789012345');

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('name="marketing"', $body);
        $this->assertStringNotContainsString('name="analytics"', $body);
        $this->assertStringContainsString(esc(lang('Consent.banner.textMarketing', ['Google Ads, Meta'])), $body);
        $this->assertStringNotContainsString('Google Analytics', $body);
    }

    public function testBothCategoriesWhenBothKindsOfToolAreSet(): void
    {
        $this->useGoogleAnalytics();
        service('settings')->set('Consent.metaPixelId', '123456789012345');

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('name="analytics"', $body);
        $this->assertStringContainsString('name="marketing"', $body);
        $this->assertStringContainsString(esc(lang('Consent.banner.textBoth', ['Google Analytics', 'Meta'])), $body);
    }

    public function testAcceptAllGrantsOnlyTheCategoriesOnOffer(): void
    {
        service('settings')->set('Consent.metaPixelId', '123456789012345');

        $this->postWithToken('cookies', ['choice' => 'all', 'analytics' => '1', 'back' => '/']);

        $this->seeInDatabase('consent_records', ['analytics' => 0, 'marketing' => 1]);
    }

    public function testBannerIsALabelledRegionAndRejectIsAsEasyAsAccept(): void
    {
        $this->useGoogleAnalytics();

        $body = $this->body($this->get('/'));

        $this->assertMatchesRegularExpression('/role="region" aria-labelledby="consent-title"/', $body);
        $this->assertStringContainsString('id="consent-title"', $body);
        $this->assertStringContainsString('name="choice" value="none" class="btn btn-primary"', $body);
        $this->assertStringContainsString('name="choice" value="all" class="btn btn-primary"', $body);
    }

    public function testAddingAToolThroughTheSettingsAsksEveryoneAgain(): void
    {
        $this->useGoogleAnalytics();
        $this->postWithToken('cookies', ['choice' => 'all', 'back' => '/']);
        $this->seeInDatabase('consent_records', ['analytics' => 1, 'marketing' => 0, 'version' => 1]);

        $settings = new ConsentSettings();
        $settings->save($settings->normalize([...$settings->all(), 'metaPixelId' => '123456789012345']), false);

        $this->assertSame(2, (new Tools())->version());
        $this->withConsentCookie($this->cookieValue(1, true, false, ['analytics']));
        $body = $this->body($this->get('/'));
        $this->assertStringContainsString('data-consent-banner', $body);
        $this->assertFalse($this->state($body)['marketing']);
    }

    public function testAnOldMarketingYesDoesNotEnableAToolAddedLater(): void
    {
        $this->useGoogleAnalytics();
        // From before the offer was kept: marketing granted by "accept all"
        $this->withConsentCookie($this->cookieValue(1, true, true));

        $settings = new ConsentSettings();
        $settings->save($settings->normalize([...$settings->all(), 'metaPixelId' => '123456789012345']), false);

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('data-consent-banner', $body);
        $this->assertFalse($this->state($body)['decided']);
        $this->assertFalse($this->state($body)['marketing']);
    }

    public function testAToolAddedOutsideTheSettingsIsAskedAboutToo(): void
    {
        $this->useGoogleAnalytics();
        // Chosen when only analytics was on offer; Meta arrives through config
        $this->withConsentCookie($this->cookieValue(1, true, true, ['analytics']));
        service('settings')->set('Consent.metaPixelId', '123456789012345');

        $body = $this->body($this->get('/'));

        $this->assertStringContainsString('data-consent-banner', $body);
        $this->assertFalse($this->state($body)['marketing']);
    }

    public function testStateNeverGrantsACategoryWithoutATool(): void
    {
        $this->useGoogleAnalytics();
        $this->withConsentCookie($this->cookieValue(1, true, true));

        $this->assertFalse($this->state($this->body($this->get('/')))['marketing']);
    }

    public function testACraftedChoiceForACategoryNotOnOfferStoresNothingTrue(): void
    {
        $this->useGoogleAnalytics();

        $this->postWithToken('cookies', ['choice' => 'custom', 'marketing' => '1', 'back' => '/']);

        $this->seeInDatabase('consent_records', ['analytics' => 0, 'marketing' => 0]);
        $this->dontSeeInDatabase('consent_records', ['marketing' => 1]);
    }

    public function testTheBannerSaysConsentCanBeWithdrawn(): void
    {
        $this->useGoogleAnalytics();

        $text = lang('Consent.banner.textAnalytics', ['Google Analytics']);

        $this->assertStringContainsString(esc($text), $this->body($this->get('/')));
        $this->assertMatchesRegularExpression('/odvolať|withdraw/', $text);
    }

    public function testTheSettingsPageWithoutToolsHasNoForm(): void
    {
        $page = $this->get('cookies');

        $page->assertSee(lang('Consent.page.noOptional'));
        $this->assertStringNotContainsString('data-consent-form', $this->body($page));

        $this->postWithToken('cookies', ['choice' => 'all', 'back' => '/']);
        $this->dontSeeInDatabase('consent_records', ['version' => 1]);
    }

    public function testTheSettingsPageListsOnlyTheOfferedCategoriesInTheCurrentChoice(): void
    {
        $this->useGoogleAnalytics();
        $this->withConsentCookie($this->cookieValue(1, true, true));

        $body = $this->body($this->get('cookies'));

        $this->assertStringContainsString(esc(lang('Consent.page.currentAnalytics', [lang('Consent.page.yes')])), $body);
        $this->assertStringNotContainsString(esc(lang('Consent.page.currentMarketing', [lang('Consent.page.yes')])), $body);
    }

    private function useGoogleAnalytics(): void
    {
        service('settings')->set('Consent.ga4Ids', 'G-ABC123');
    }

    /**
     * @param list<string>|null $offered null: as a cookie from before the offer was kept (both)
     */
    private function cookieValue(int $version, bool $analytics, bool $marketing, ?array $offered = null): string
    {
        $response = service('response');
        $choice   = $offered === null
            ? new ConsentChoice('01JD0000000000000000000000', $version, $analytics, $marketing, time())
            : new ConsentChoice('01JD0000000000000000000000', $version, $analytics, $marketing, time(), $offered);
        (new ConsentCookie())->write($response, $choice);

        return (string) $response->getCookie('consent')?->getValue();
    }

    /**
     * @return array<string, mixed>
     */
    private function state(string $body): array
    {
        preg_match('/id="consent-state" hidden data-consent="([^"]*)"/', $body, $match);

        return (array) json_decode(html_entity_decode($match[1] ?? 'null', ENT_QUOTES), true);
    }

    private function body(TestResponse $result): string
    {
        return (string) $result->response()->getBody();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function postWithToken(string $uri, array $data): TestResponse
    {
        $tokenName = config('Security')->tokenName;
        $hash      = bin2hex(random_bytes(16));
        Services::resetSingle('security');

        return $this->withSession([$tokenName => $hash])->post($uri, [...$data, $tokenName => $hash]);
    }

    private function withConsentCookie(string $value): void
    {
        $request = service('incomingrequest', null, false);
        $request->setGlobal('cookie', ['consent' => $value]);
        Services::injectMock('request', $request);
    }
}
