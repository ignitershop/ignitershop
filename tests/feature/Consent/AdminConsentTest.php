<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use IgniterShop\Consent\Libraries\Tools;
use IgniterShop\Testing\AdminFeatureTestCase;

/**
 * @internal
 */
final class AdminConsentTest extends AdminFeatureTestCase
{
    public function testAdminWithoutSettingsPermissionIsDenied(): void
    {
        $this->actingAs($this->admin())->get('admin/consent')->assertRedirect();

        $this->postAs($this->admin(), 'admin/consent', ['ga4Ids' => 'G-ABC123']);
        $this->assertSame([], (new Tools())->ga4Ids());
    }

    public function testSuperadminSetsTheTools(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/consent', [
            'ga4Ids'         => ' g-abc123 ,G-XYZ789 ',
            'googleAdsId'    => 'aw-123456789',
            'metaPixelId'    => '123456789012345',
            'umamiSrc'       => 'https://stats.example.com/script.js',
            'umamiWebsiteId' => '1A2B3C4D-1234-5678-9ABC-123456789ABC',
        ]);

        $result->assertRedirectTo(url_to('admin-consent'));
        $tools = new Tools();
        $this->assertSame(['G-ABC123', 'G-XYZ789'], $tools->ga4Ids());
        $this->assertSame('AW-123456789', $tools->googleAdsId());
        $this->assertSame('123456789012345', $tools->metaPixelId());
        $this->assertSame('1a2b3c4d-1234-5678-9abc-123456789abc', $tools->umami()['websiteId'] ?? null);
        $this->assertSame(2, $tools->version()); // categories were newly offered: everyone is asked
        $this->seeInDatabase('audit_logs', ['action' => 'settings.updated']);
    }

    public function testInvalidIdsAreRefused(): void
    {
        $result = $this->postAs($this->userInGroup('superadmin'), 'admin/consent', [
            'ga4Ids'      => 'G-OK123, UA-12345-1',
            'googleAdsId' => '123',
            'metaPixelId' => 'abc',
            'umamiSrc'    => 'javascript:alert(1)',
        ]);

        $result->assertOK();
        $result->assertSee(lang('Consent.admin.invalid.ga4Ids'));
        $result->assertSee(lang('Consent.admin.invalid.googleAdsId'));
        $result->assertSee(lang('Consent.admin.invalid.metaPixelId'));
        $result->assertSee(lang('Consent.admin.invalid.umamiSrc'));
        $this->assertSame([], (new Tools())->ga4Ids());
    }

    public function testAskingAgainRaisesTheVersion(): void
    {
        $this->postAs($this->userInGroup('superadmin'), 'admin/consent', ['ga4Ids' => 'G-ABC123', 'askAgain' => '1'])->assertRedirect();

        $this->assertSame(2, (new Tools())->version());
    }
}
